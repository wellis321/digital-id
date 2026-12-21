<?php
/**
 * Share buttons for the signed-out front page: plain links to each network's own share address (nothing is loaded
 * from them and nothing is sent until someone presses one). "Share…" and "Copy link" are added by assets/js/share.js
 * only where they can work. No cookies, no tracking, no third-party scripts, no inline styles or handlers.
 */
const SHARE_NAME = 'Digital ID';
const SHARE_TAGLINE = 'Digital ID cards for care staff, checked in seconds with a QR code.';

/** Absolute address of the front page (the same one the suite map links to). */
function share_page_url(): string { return rtrim((string) APP_URL, '/') . '/'; }

/** Absolute address of the link-preview picture (1200x630). */
function share_image_url(): string { return rtrim((string) APP_URL, '/') . url('assets/og/digital-id.jpg'); }

function share_text(): string { return SHARE_NAME . ': ' . SHARE_TAGLINE; }

/** Open Graph and Twitter card tags for the front page <head>. */
function share_meta_tags(): string
{
    $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES);
    return '<meta property="og:site_name" content="' . $e(SHARE_NAME) . '">' . "\n    "
        . '<meta property="og:url" content="' . $e(share_page_url()) . '">' . "\n    "
        . '<meta property="og:image" content="' . $e(share_image_url()) . '">' . "\n    "
        . '<meta property="og:image:width" content="1200">' . "\n    "
        . '<meta property="og:image:height" content="630">' . "\n    "
        . '<meta name="twitter:card" content="summary_large_image">' . "\n    "
        . '<meta name="twitter:title" content="' . $e(SHARE_NAME) . '">' . "\n    "
        . '<meta name="twitter:image" content="' . $e(share_image_url()) . '">' . "\n";
}

function share_buttons(): string
{
    $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES);
    $url = share_page_url(); $text = share_text();
    $u = rawurlencode($url); $t = rawurlencode($text); $tu = rawurlencode($text . ' ' . $url);
    $nets = [
        'WhatsApp' => 'https://wa.me/?text=' . $tu,
        'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
        'X'        => 'https://x.com/intent/post?text=' . $t . '&url=' . $u,
        'Bluesky'  => 'https://bsky.app/intent/compose?text=' . $tu,
        'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u,
        'Email'    => 'mailto:?subject=' . rawurlencode($text) . '&body=' . rawurlencode($text . "\n\n" . $url),
    ];
    $o = '<aside class="share" aria-labelledby="share-h" data-share-url="' . $e($url) . '" data-share-text="' . $e($text) . '">'
       . '<h2 class="share__h" id="share-h">Know a care provider who would like to try this?</h2>'
       . '<p class="share__lede">Send them this page. Nothing is shared until you press one.</p><ul class="share__list">';
    foreach ($nets as $name => $href) {
        $ext = !str_starts_with($href, 'mailto:');
        $o .= '<li><a class="share__btn" href="' . $e($href) . '"' . ($ext ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . $e($name) . ($ext ? '<span class="sr-only"> (opens in a new tab)</span>' : '') . '</a></li>';
    }
    $o .= '<li><a class="share__btn share__btn--pic" href="' . $e(url('assets/og/digital-id.jpg')) . '" download>Download the picture</a></li>';
    return $o . '</ul></aside>';
}
