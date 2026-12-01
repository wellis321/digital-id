<?php
/**
 * Digital ID's map for OrgExport: what is left out of an organisation's export and why. OrgExport refuses to run if a new table or
 * secret-looking column is not accounted for here, and tests/org_export.php checks it on every run. The reasons are printed in the
 * export's README for the provider to read: keep them plain.
 */
final class ExportMap
{
    /** Settings whose value is a key or secret (sealed or not): these rows stay out. */
    private const SECRET_SETTING = '/secret|api_key|token|password|sealed/i';

    /** @return array<string,mixed> */
    public static function config(int $org): array
    {
        return [
            'product' => 'Digital ID',
            'leave_out_tables' => [
                'roles' => 'the fixed list of kinds of login, the same for everyone',
                'login_links' => 'emailed sign-in links; only a fingerprint of each is ever kept',
                'recovery_codes' => 'fingerprints of two-step recovery codes, which are sign-in secrets',
                'user_security' => 'the secret behind each person\'s two-step sign-in app',
                'care_core_events' => 'a short log of messages received from Care Core, used to ignore repeats; Care Core holds the originals',
                'entra_sync' => 'working records of the Microsoft sync, which Microsoft holds the originals of',
                'microsoft_365_sync_log' => 'a technical log of the Microsoft sync',
            ],
            'leave_out_columns' => [
                'users.password_hash' => 'a password fingerprint',
                'users.verification_token' => 'a one-off code used to confirm an email address',
                'users.verification_token_expires_at' => 'when that one-off code stops working',
                'digital_id_cards.qr_token' => 'the secret inside each card\'s QR code (anyone holding it could present the card)',
                'digital_id_cards.nfc_token' => 'the secret inside each card\'s tap code',
                'digital_id_cards.qr_token_expires_at' => 'when that secret stops working',
                'digital_id_cards.nfc_token_expires_at' => 'when that secret stops working',
            ],
            // Fingerprints of the photograph and signature last copied from Care Core: they say whether the picture changed, they are not secrets.
            'keep_columns' => ['employees.care_core_photo_hash', 'employees.care_core_signature_hash'],
            'rows' => [
                'organisation_settings' => static fn(array $r): ?array => preg_match(self::SECRET_SETTING, (string) $r['setting_key']) ? null : $r,
            ],
            'rows_why' => ['organisation_settings' => 'they hold the keys and secrets for Care Core, Microsoft or Staff Service sign-in'],
            'files' => self::files($org),
            'readme_warnings' => [
                'It includes every member of staff\'s name, job, photograph and the history of who checked their card, with times.',
                'In files/, the staff photographs (approved and waiting), and your organisation logo. The spreadsheets say which record each belongs to.',
            ],
        ];
    }

    /** This organisation's uploaded files: zip name => path on disk. Only paths inside uploads/ are ever followed. */
    private static function files(int $org): array
    {
        $db = getDbConnection();
        $root = realpath(UPLOADS_PATH);
        $paths = [];
        foreach ([['employees', 'organisation_id'], ['people', 'organisation_id']] as [$t, $c]) {
            $st = $db->prepare("SELECT photo_path, photo_pending_path FROM `$t` WHERE `$c` = ?");
            $st->execute([$org]);
            foreach ($st->fetchAll(PDO::FETCH_NUM) as $row) foreach ($row as $p) if ($p) $paths[] = (string) $p;
        }
        $st = $db->prepare('SELECT logo_path FROM organisations WHERE id = ?');
        $st->execute([$org]);
        if ($l = $st->fetchColumn()) $paths[] = (string) $l;
        $out = [];
        foreach (array_unique($paths) as $p) {
            if (!str_starts_with($p, 'uploads/')) continue;
            $full = realpath(dirname(UPLOADS_PATH) . '/' . $p);
            if ($root === false || $full === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR) || !is_file($full)) continue;
            $out[substr($p, strlen('uploads/'))] = $full;
        }
        return $out;
    }

    /** Write the export for one organisation into $dir. @return array<string,mixed> the manifest */
    public static function run(int $org, string $dir, ?string $password = null): array
    {
        $name = (string) (function () use ($org) { $s = getDbConnection()->prepare('SELECT name FROM organisations WHERE id = ?'); $s->execute([$org]); return $s->fetchColumn(); })();
        if ($name === '') throw new RuntimeException('No such organisation.');
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException("Cannot create $dir");
        @chmod($dir, 0700);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        $path = rtrim($dir, '/') . '/digital-id-export-' . $org . '-' . ($slug ?: 'organisation') . '-' . gmdate('Ymd-His') . '.zip';
        return OrgExport::write(getDbConnection(), $org, $path, self::config($org), $password);
    }
}
