<?php
/**
 * Join this installation to Care Core from the server, using the hand-over file Care Core's scripts/connect-product.php wrote. In Care Core:
 *   php scripts/connect-product.php <slug> "Digital ID" https://id.example.org --out=/path/handover.json \
 *       --scopes=people.read,staff.read,compliance.read,webhooks.manage --no-webhook --callback=/care-core-login.php
 * then here:
 *   php scripts/connect-care-core.php /path/handover.json [organisation-id]
 * Connects, registers for changes, brings in the staff, switches on "Sign in with Care Core" (emailed links keep working), then DELETES the
 * hand-over file. Nothing in the file is ever printed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';

$file = (string) ($argv[1] ?? '');
$h = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
if (!is_array($h) || empty($h['care_core_url']) || empty($h['api_key'])) { fwrite(STDERR, "Usage: php scripts/connect-care-core.php /path/handover.json [organisation-id]\n"); exit(1); }
CareCore::ensureSchema();
$orgs = getDbConnection()->query('SELECT id, name FROM organisations ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$org = isset($argv[2]) ? (int) $argv[2] : (count($orgs) === 1 ? (int) array_key_first($orgs) : 0);
if (!isset($orgs[$org])) { fwrite(STDERR, "Say which organisation (its number): there is not exactly one here.\n"); exit(1); }
try {
    $r = CareCore::connect($org, (string) $h['care_core_url'], (string) $h['api_key']);
} catch (Throwable $e) { fwrite(STDERR, 'Not connected: ' . $e->getMessage() . "\n"); exit(1); }
echo "Connected \"{$orgs[$org]}\" to Care Core at {$h['care_core_url']}.\n";
echo "First read: {$r['created']} added, {$r['updated']} updated, {$r['photos']} photographs, " . count($r['errors']) . " problems.\n";
foreach ($r['errors'] as $e) echo "  - $e\n";
if (!empty($h['client_id']) && !empty($h['client_secret'])) {
    $s = CareCoreSignIn::save($org, (string) $h['client_id'], (string) $h['client_secret'], true, false);
    echo $s === true ? "Sign in with Care Core is on.\n" : "Sign-in not switched on: $s\n";
}
@unlink($file);
echo is_file($file) ? "WARNING: the hand-over file could not be deleted; delete it yourself.\n" : "Hand-over file deleted.\n";
