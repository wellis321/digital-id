<?php
/**
 * Everything for one organisation in one file: its own records and photographs, nobody else's, no sign-in secrets, and it stops if anything is unaccounted for.
 * Needs a database (DB_NAME=digital_ids_test php tests/org_export.php). Makes two organisations of its own and removes them again.
 */
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__) . '/config/config.php';
$pass = $fail = 0;
function ok(bool $c, string $w): void { global $pass, $fail; if ($c) { $pass++; echo "ok   $w\n"; } else { $fail++; echo "FAIL $w\n"; } }
Schema::apply();
$db = getDbConnection();
$ins = function (string $sql, array $a) use ($db): int { $db->prepare($sql)->execute($a); return (int) $db->lastInsertId(); };
$tag = bin2hex(random_bytes(3)); $made = [];
$tmp = sys_get_temp_dir() . '/did-export-' . $tag; mkdir($tmp, 0700);
$mk = function (string $name, string $word) use ($ins, $tag, &$made) {
    $o = $ins('INSERT INTO organisations (name, domain, seats_allocated) VALUES (?, ?, 10)', [$name . ' ' . $tag, strtolower($word) . "$tag.test"]);
    $u = $ins('INSERT INTO users (organisation_id, email, password_hash, first_name, last_name) VALUES (?, ?, ?, ?, ?)', [$o, "$word@$word$tag.test", password_hash('Secret-Passw0rd-' . $word, PASSWORD_DEFAULT), $word, 'Person']);
    $photo = 'uploads/employees/zz' . $word . $tag . '.jpg';
    @mkdir(UPLOADS_PATH . '/employees', 0755, true);
    file_put_contents(dirname(UPLOADS_PATH) . '/' . $photo, 'PHOTO-OF-' . $word);
    $e = $ins('INSERT INTO employees (user_id, organisation_id, employee_reference, photo_path) VALUES (?, ?, ?, ?)', [$u, $o, "REF-$word", $photo]);
    $c = $ins('INSERT INTO digital_id_cards (employee_id, qr_token, nfc_token) VALUES (?, ?, ?)', [$e, "QRSECRET$word", "NFCSECRET$word"]);
    $ins("INSERT INTO verification_logs (id_card_id, employee_id, verification_type, verification_result) VALUES (?, ?, 'visual', 'success')", [$c, $e]);
    $ins("INSERT INTO organisation_settings (organisation_id, setting_key, setting_value) VALUES (?, 'care_core_api_key', ?)", [$o, "SEALEDKEY$word"]);
    $ins("INSERT INTO organisation_settings (organisation_id, setting_key, setting_value) VALUES (?, 'reference_prefix', ?)", [$o, "PFX$word"]);
    $made[] = [$o, $u, dirname(UPLOADS_PATH) . '/' . $photo];
    return [$o, $e, $photo];
};
[$a] = $mk('Heatherfold Care', 'Alpha'); [$b] = $mk('Zzyzx Other Homes', 'Quillfeather');
$read = function (string $zip, ?string $pw = null): array {
    $z = new ZipArchive(); if ($z->open($zip) !== true) return [];
    if ($pw !== null) $z->setPassword($pw);
    $out = []; for ($i = 0; $i < $z->numFiles; $i++) $out[$z->getNameIndex($i)] = (string) $z->getFromIndex($i);
    $z->close(); return $out;
};
try {
    $man = ExportMap::run($a, $tmp . '/out'); $e = $read($man['file']); $all = implode("\n", $e);
    ok($man['tables']['employees']['rows'] === 1 && $man['tables']['digital_id_cards']['rows'] === 1 && $man['tables']['verification_logs']['rows'] === 1 && $man['tables']['organisations']['rows'] === 1, 'export: this organisation\'s staff, cards and check history are there');
    ok(!str_contains($all, 'Quillfeather') && !str_contains($all, 'Zzyzx') && !str_contains($all, 'PHOTO-OF-Quillfeather'), 'export: nothing of the other organisation is in it');
    ok(str_contains($all, 'PFXAlpha') && !str_contains($all, 'SEALEDKEY'), 'export: ordinary settings are kept, keys and secrets are not');
    ok(!str_contains($all, '$2y$') && !str_contains($all, 'QRSECRET') && !str_contains($all, 'NFCSECRET'), 'export: no password fingerprint and no card secret');
    ok(count(array_filter(array_keys($e), fn($n) => str_starts_with($n, 'files/'))) === 1 && ($e['files/employees/zzAlpha' . $tag . '.jpg'] ?? '') === 'PHOTO-OF-Alpha', 'export: the photograph is there, and only this organisation\'s');
    $names = array_column($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM), 0); $left = array_keys((array) $man['tables_left_out']); $once = true; $counts = true;
    foreach ($names as $t) { if (!(isset($man['tables'][$t]) xor in_array($t, $left, true))) $once = false; if (isset($man['tables'][$t]) && count((array) json_decode($e["exact/$t.json"] ?? '[]', true)) !== $man['tables'][$t]['rows']) $counts = false; }
    ok($once && $counts, 'export: every table is in the export or named as left out, with the rows the manifest says');
    ok((fileperms($man['file']) & 0777) === 0600, 'export: only the service can read the file');
    ok(str_contains($e['README.txt'], 'organisation_settings') && str_contains($e['README.txt'], 'qr_token'), 'export: the README says what was left out and why');
    unlink($man['file']);
    $mb = ExportMap::run($b, $tmp . '/out', 'correct horse battery staple'); $locked = $read($mb['file']); $eb = $read($mb['file'], 'correct horse battery staple');
    ok(str_contains(implode("\n", $eb), 'Quillfeather') && !str_contains(implode("\n", $eb), 'Heatherfold') && ($locked['README.txt'] ?? 'x') === '', 'export: the second gets its own, nothing of the first, and is locked with its password');
    unlink($mb['file']);
    // a photograph path that points outside uploads/ is never followed
    $db->prepare('UPDATE employees SET photo_path = ? WHERE organisation_id = ?')->execute(['uploads/../.env', $a]);
    $m3 = ExportMap::run($a, $tmp . '/out'); ok($m3['uploaded_files']['count'] === 0 && !str_contains(implode("\n", $read($m3['file'])), 'DB_PASS'), 'export: a path that climbs out of uploads is not followed');
    unlink($m3['file']);
    // a table nobody has decided about stops it
    $db->exec('CREATE TABLE zz_orphan (id INT PRIMARY KEY)'); $msg = '';
    try { OrgExport::plan($db, $a, ExportMap::config($a)); } catch (RuntimeException $x) { $msg = $x->getMessage(); }
    $db->exec('DROP TABLE zz_orphan'); ok(str_contains($msg, 'zz_orphan'), 'export: a table nobody has decided about stops it');
    $db->exec('ALTER TABLE employees ADD COLUMN zz_api_secret VARCHAR(20) NULL'); $msg = '';
    try { OrgExport::plan($db, $a, ExportMap::config($a)); } catch (RuntimeException $x) { $msg = $x->getMessage(); }
    $db->exec('ALTER TABLE employees DROP COLUMN zz_api_secret'); ok(str_contains($msg, 'zz_api_secret'), 'export: a new column that looks like a secret stops it');
} finally {
    foreach ($made as [$o, $u, $f]) { @unlink($f); $db->prepare('DELETE FROM organisations WHERE id = ?')->execute([$o]); $db->prepare('DELETE FROM users WHERE id = ?')->execute([$u]); }
    foreach (glob("$tmp/out/*") ?: [] as $f) @unlink($f); @rmdir("$tmp/out"); @rmdir($tmp);
}
echo "$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
