<?php
/**
 * A real installation is not a shop window. The pages that describe and sell Digital ID, and the forms that ask for an account, exist only
 * on the public demonstration; on a real installation they are not found, and a stranger is asked to sign in. Every page in public/ is in
 * one list or the other (tests/real_site.py fails when a new one is in neither).
 */
const DEMO_ONLY_PAGES = [
    'case-studies.php', 'contact.php', 'demo-enter.php', 'demo-id-card.php', 'docs.php', 'docs-admin-guide.php', 'docs-building-access.php',
    'docs-check-in-sessions.php', 'docs-entra-integration.php', 'docs-getting-started.php', 'docs-import-export.php', 'docs-mcp-integration.php',
    'docs-organisational-structure.php', 'docs-pwa.php', 'docs-security.php', 'docs-staff-service.php', 'docs-troubleshooting.php',
    'docs-user-guide.php', 'docs-user-stories.php', 'docs-verification.php', 'features.php', 'generate-icons.php', 'housing-social-care.php',
    'register.php', 'request-access.php', 'security.php',
];

/** Called once the application has loaded. */
function real_site_guard(): void
{
    if (DEMO_MODE || PHP_SAPI === 'cli') return;
    $script = (string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if (dirname($script) !== realpath(PUBLIC_PATH) || !in_array(basename($script), DEMO_ONLY_PAGES, true)) return;
    require PUBLIC_PATH . '/404.php';
    exit;
}
