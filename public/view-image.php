<?php
/**
 * Serve a photograph, signature or logo from outside the public folder, only to someone allowed to see it (see ImageAccess).
 * Every refusal looks the same as a missing file, so nobody can find out which file names exist.
 */

require_once dirname(__DIR__) . '/config/config.php';

$refuse = static function (): never {
    http_response_code(404);
    header('Cache-Control: no-store');
    die('Image not found');
};

$requested = $_GET['path'] ?? '';
if (!is_string($requested)) $refuse();
$path = ImageAccess::normalise($requested);
if ($path === null) $refuse();

$until = is_string($_GET['until'] ?? null) ? $_GET['until'] : '';
$sig = is_string($_GET['sig'] ?? null) ? $_GET['sig'] : '';
if (!ImageAccess::signedFor($path, $until, $sig) && !ImageAccess::userMay($path)) $refuse();

$fullPath = dirname(__DIR__) . '/' . $path;
$mimeType = mime_content_type($fullPath);
if (!in_array($mimeType, ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'], true)) $refuse();

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($fullPath);
exit;
