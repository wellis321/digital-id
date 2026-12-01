<?php
/**
 * Write the settings file for a new REAL installation (never a demonstration), once. It refuses if .env already exists.
 *   php scripts/init-env.php --url=https://id.example.org --db=NAME --user=USER --pass=PASSWORD [--db-host=localhost]
 *       [--mail-from=/path/to/another/.env] [--contact=help@example.org]
 * --mail-from copies the mail server settings (SMTP_*, and the sending address) from another installation's file, so the mailbox password
 * never has to be typed or shown again. APP_KEY is made here: it seals the keys that join this product to others and signs picture links,
 * so back it up with the database and never change it.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$o = getopt('', ['url:', 'db:', 'user:', 'pass:', 'db-host::', 'mail-from::', 'contact::']);
$env = dirname(__DIR__) . '/.env';
if (is_file($env)) { fwrite(STDERR, ".env already exists: nothing changed.\n"); exit(1); }
foreach (['url', 'db', 'user', 'pass'] as $k) if (empty($o[$k])) { fwrite(STDERR, "Usage: php scripts/init-env.php --url=https://... --db=NAME --user=USER --pass=PASSWORD [--db-host=...] [--mail-from=/path/.env] [--contact=address]\n"); exit(1); }
if (!preg_match('~^https://[a-z0-9.-]+$~', (string) $o['url']) || stripos((string) $o['db'], 'demo') !== false) { fwrite(STDERR, "The address must be https with no path, and the database must not be a demonstration one.\n"); exit(1); }
foreach (['db', 'user', 'pass'] as $k) if (preg_match('/["\'\r\n]|^\s|\s$/', (string) $o[$k])) { fwrite(STDERR, "The database name, user and password cannot hold quotation marks, line breaks or spaces at either end.\n"); exit(1); }

$mail = [];
if (!empty($o['mail-from']) && is_file((string) $o['mail-from'])) {
    foreach (file((string) $o['mail-from'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        // The sending address is called FROM_EMAIL in most products of the suite and MAIL_FROM here.
        if (preg_match('/^\s*(SMTP_[A-Z]+|MAIL_FROM|FROM_EMAIL|MAIL_REPLY_TO)\s*=\s*(.*)$/', $line, $m)) $mail[$m[1] === 'FROM_EMAIL' ? 'MAIL_FROM' : $m[1]] = trim($m[2]);
    }
}
$contact = (string) ($o['contact'] ?? '') ?: trim((string) ($mail['MAIL_REPLY_TO'] ?? $mail['MAIL_FROM'] ?? ''), "\"' ");
if ($contact !== '' && !filter_var($contact, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "The contact address does not look like an email address.\n"); exit(1); }

$lines = ['APP_ENV=production', 'APP_NAME="Digital ID"', 'APP_URL=' . $o['url'], 'APP_KEY=' . base64_encode(random_bytes(32)), 'DEMO_MODE=false',
    'DB_HOST=' . (($o['db-host'] ?? '') ?: 'localhost'), 'DB_NAME=' . $o['db'], 'DB_USER=' . $o['user'], 'DB_PASS="' . $o['pass'] . '"', 'DB_CHARSET=utf8mb4',
    'MAIL_FROM_NAME="Digital ID"', 'USE_STAFF_SERVICE=false'];
if ($contact !== '') $lines[] = 'CONTACT_EMAIL=' . $contact;
foreach ($mail as $k => $v) $lines[] = "$k=$v";
$old = umask(0077);
file_put_contents($env, implode("\n", $lines) . "\n", LOCK_EX);
umask($old);
chmod($env, 0600);
echo "Settings written for {$o['url']} (database {$o['db']}; " . count($mail) . " mail settings copied). Back up APP_KEY with the database.\n";
