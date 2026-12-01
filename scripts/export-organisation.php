<?php
/**
 * Everything Digital ID holds for one organisation, in one zip it can open: a spreadsheet and an exact file for every kind of record, and its photographs.
 *   php scripts/export-organisation.php <organisation-id> [--to=DIR] [--password-stdin]
 *   php scripts/export-organisation.php --check     writes nothing: confirms every table and column is accounted for, and that this server can lock a zip
 * With --password-stdin the zip is locked (AES-256) with the password read from standard input, so it is never on the command line:
 *   echo 'the password' | php scripts/export-organisation.php 1 --password-stdin
 * The file is written to ../exports-digitalid/ (beside, not inside, the web folder) unless --to says otherwise.
 * IT HOLDS STAFF NAMES, PHOTOGRAPHS AND CARD CHECK HISTORY. Hand it over safely, tell the provider the password another way, then delete it here.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';

if (in_array('--check', $argv, true)) {
    try {
        $orgs = getDbConnection()->query('SELECT id FROM organisations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($orgs ?: [0] as $o) $plan = OrgExport::plan(getDbConnection(), (int) $o, ExportMap::config((int) $o));
    } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    $lock = class_exists('ZipArchive') && defined('ZipArchive::EM_AES_256');
    echo 'Export check: ' . count($plan) . ' kinds of record accounted for, for ' . count($orgs) . ' organisation(s). ' . ($lock ? 'This server can lock a zip with a password.' : 'THIS SERVER CANNOT LOCK A ZIP WITH A PASSWORD.') . "\n";
    exit($lock ? 0 : 1);
}
$id = 0; $dir = dirname(ROOT_PATH) . '/exports-digitalid'; $password = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--to=')) $dir = rtrim(substr($a, 5), '/');
    elseif ($a === '--password-stdin') $password = rtrim((string) fgets(STDIN), "\r\n");
    elseif (ctype_digit($a)) $id = (int) $a;
}
$st = getDbConnection()->prepare('SELECT COUNT(*) FROM organisations WHERE id = ?'); $st->execute([$id]);
if ($id === 0 || !(int) $st->fetchColumn()) {
    $list = getDbConnection()->query('SELECT id, name FROM organisations ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    fwrite(STDERR, "Usage: php scripts/export-organisation.php <organisation-id> [--to=DIR] [--password-stdin]\nOrganisations here: " . implode(', ', array_map(fn($k, $v) => "$k = $v", array_keys($list), $list)) . "\n");
    exit(1);
}
try { $man = ExportMap::run($id, $dir, $password); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
echo "Export written: {$man['file']}\n";
echo '  ' . count($man['tables']) . ' kinds of record, ' . number_format(array_sum(array_column($man['tables'], 'rows'))) . ' rows, ' . number_format($man['uploaded_files']['count']) . ' uploaded files, ' . number_format($man['bytes']) . " bytes\n";
echo $man['password_protected'] ? "  Locked with the password you gave.\n" : "  NOT password-protected. Use --password-stdin before sending it anywhere.\n";
echo "  It holds personal information: hand it over safely, then delete it from here.\n";
