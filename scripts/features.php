<?php
/**
 * Switch an optional part of Digital ID on or off for one organisation.
 *   php scripts/features.php                          what each organisation has on
 *   php scripts/features.php 1 check_ins on           (or: off)
 *   php scripts/features.php 1 microsoft off
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';
$db = getDbConnection();
$orgs = $db->query('SELECT id, name FROM organisations ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
[, $id, $feature, $state] = array_pad($argv, 4, null);
if ($id !== null) {
    if (!ctype_digit($id) || !isset($orgs[(int) $id]) || !isset(Features::ALL[$feature ?? '']) || !in_array($state, ['on', 'off'], true)) {
        fwrite(STDERR, "Usage: php scripts/features.php [organisation-id " . implode('|', array_keys(Features::ALL)) . " on|off]\n");
        exit(1);
    }
    Features::set((int) $id, $feature, $state === 'on');
}
foreach ($orgs as $org => $name) {
    echo "$org  $name\n";
    foreach (Features::ALL as $key => $label) echo '     ' . str_pad($key, 12) . (Features::on((int) $org, $key) ? 'on ' : 'off') . "  $label\n";
}
