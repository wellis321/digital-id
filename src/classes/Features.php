<?php
/**
 * Parts of Digital ID that are off unless an organisation has asked for them: check-in sessions, and the Microsoft connection (sign-in with a
 * Microsoft account, bringing people in from Entra, and Microsoft 365 sync). Switched on for one organisation at a time, by whoever runs the
 * installation:  php scripts/features.php
 * Off means off: the pages and APIs are not found, the links are not shown, and nothing is sent to Microsoft. Records already made are kept.
 * The public demonstration shows check-in sessions.
 */
class Features
{
    public const ALL = [
        'check_ins' => 'Check-in sessions',
        'microsoft' => 'Microsoft sign-in and Microsoft 365',
    ];

    public static function on(int $organisationId, string $feature): bool
    {
        if (!isset(self::ALL[$feature])) throw new InvalidArgumentException('unknown feature');
        if (DEMO_MODE && $feature === 'check_ins') return true;
        if ($organisationId < 1) return false;
        try {
            CareCore::ensureSchema();
            return CareCore::get($organisationId, 'feature_' . $feature) === '1';
        } catch (Throwable $e) {
            error_log('feature check failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function set(int $organisationId, string $feature, bool $on): void
    {
        if (!isset(self::ALL[$feature])) throw new InvalidArgumentException('unknown feature');
        CareCore::ensureSchema();
        $db = getDbConnection();
        if (!$on) {
            $db->prepare('DELETE FROM organisation_settings WHERE organisation_id = ? AND setting_key = ?')->execute([$organisationId, 'feature_' . $feature]);
            return;
        }
        $db->prepare("INSERT INTO organisation_settings (organisation_id, setting_key, setting_value) VALUES (?, ?, '1') ON DUPLICATE KEY UPDATE setting_value = '1'")
            ->execute([$organisationId, 'feature_' . $feature]);
    }

    /** For a page or API of a part that may be off: call after the sign-in and role checks. Stops with "not found" when it is off. */
    public static function required(string $feature): void
    {
        if (self::on((int) Auth::getOrganisationId(), $feature)) return;
        http_response_code(404);
        if (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/')) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => self::ALL[$feature] . ' is not switched on for your organisation.']);
            exit;
        }
        $pageTitle = 'Not switched on';
        include INCLUDES_PATH . '/header.php';
        echo '<div class="card"><h1>Not switched on</h1><p>' . htmlspecialchars(self::ALL[$feature]) . ' is not switched on for your organisation. If you would like it, ask whoever looks after Digital ID for you.</p>'
            . '<p><a href="' . htmlspecialchars(url('index.php')) . '">Back to the home page</a></p></div>';
        include INCLUDES_PATH . '/footer.php';
        exit;
    }
}
