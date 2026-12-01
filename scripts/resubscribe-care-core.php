<?php
/**
 * Re-register Digital ID's subscription to Care Core's events for every connected organisation. Run it after a release that changes which events are needed
 * (CareCore::EVENTS), because Care Core only sends what was asked for when the subscription was made. Safe to repeat.   php scripts/resubscribe-care-core.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';
CareCore::ensureSchema();
$n = 0;
foreach (getDbConnection()->query("SELECT organisation_id FROM organisation_settings WHERE setting_key = 'care_core_webhook_id' AND setting_value <> ''")->fetchAll(PDO::FETCH_COLUMN) as $org) {
    try { CareCore::resubscribe((int) $org); echo "organisation $org: subscribed again\n"; $n++; }
    catch (Throwable $e) { fwrite(STDERR, "organisation $org: " . $e->getMessage() . "\n"); }
}
echo "$n organisation(s) done.\n";
