<?php
/**
 * Create an organisation and its first administrator, for a real installation.
 *   php scripts/create-organisation.php "Organisation name" admin@example.org "First name" "Last name" [--domain=example.org] [--seats=500]
 * There is no password: where email is set up the administrator is emailed a sign-in link (7 days, once); otherwise the link is printed
 * for you to pass on. Afterwards they sign in with an emailed link, or through Care Core.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';
if (DEMO_MODE) { fwrite(STDERR, "This is a demonstration installation: its organisation is made by scripts/demo-reset.php.\n"); exit(1); }

$args = []; $opt = ['domain' => '', 'seats' => '500'];
foreach (array_slice($argv, 1) as $a) { if (preg_match('/^--(domain|seats)=(.*)$/', $a, $m)) $opt[$m[1]] = $m[2]; else $args[] = $a; }
[$name, $email, $first, $last] = array_map('trim', array_pad($args, 4, ''));
$email = strtolower($email);
$domain = strtolower(trim($opt['domain'])) ?: substr((string) strrchr($email, '@'), 1);
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $first === '' || $last === '' || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) || !ctype_digit($opt['seats'])) {
    fwrite(STDERR, "Usage: php scripts/create-organisation.php \"Organisation name\" admin@example.org \"First name\" \"Last name\" [--domain=example.org] [--seats=500]\n"); exit(1);
}
$db = getDbConnection();
$one = static function (string $sql, array $a) use ($db) { $s = $db->prepare($sql); $s->execute($a); return $s->fetchColumn(); };
if ($one('SELECT 1 FROM users WHERE email = ?', [$email])) { fwrite(STDERR, "That email address already has a login.\n"); exit(1); }
if ($one('SELECT 1 FROM organisations WHERE domain = ?', [$domain])) { fwrite(STDERR, "An organisation already uses the domain $domain: give another with --domain=...\n"); exit(1); }
$role = $one("SELECT id FROM roles WHERE name = 'organisation_admin'", []);
if (!$role) { fwrite(STDERR, "The database is not set up: run php scripts/setup-db.php first.\n"); exit(1); }

$db->beginTransaction();
try {
    $db->prepare('INSERT INTO organisations (name, domain, seats_allocated, seats_used, main_contact_name, main_contact_email) VALUES (?, ?, ?, 1, ?, ?)')
        ->execute([mb_substr($name, 0, 255), $domain, (int) $opt['seats'], "$first $last", $email]);
    $org = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO users (organisation_id, email, password_hash, first_name, last_name, is_active, email_verified) VALUES (?, ?, ?, ?, ?, 1, 1)')
        ->execute([$org, $email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), mb_substr($first, 0, 100), mb_substr($last, 0, 100)]);   // no usable password
    $user = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$user, $role]);
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    fwrite(STDERR, 'Not done: ' . $e->getMessage() . "\n"); exit(1);
}
echo "Created \"$name\" (organisation $org) with $first $last as its administrator.\n";
[$link, $sent] = MagicLink::invite($user);
if ($sent) { echo "A sign-in link was emailed to $email (it works once and lasts 7 days).\n"; exit(0); }
echo "Email is not set up, or the message was refused. Give $email this one-time sign-in link (valid 7 days):\n$link\n";
