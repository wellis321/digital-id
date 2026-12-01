<?php
/**
 * Create or complete the database named in .env. Safe to run again, and after a restore.
 *   php scripts/setup-db.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/config.php';
echo 'Database ' . DB_NAME . ' is ready: ' . Schema::apply() . " tables.\n";
