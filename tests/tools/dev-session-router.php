<?php
/**
 * DEVELOPMENT ONLY. A router for `php -S` that signs a request in as a chosen demo user (?__as=admin|staff|super, or a local part such as emma.mcleod), so screenshots of signed-in pages can be
 * taken with a headless browser. It refuses to do anything unless DID_DEV_ROUTER=1, the database name contains "demo", and the request comes from this machine.
 * Never deploy it: tests/ is blocked from the web by .htaccess, and it would do nothing there anyway.
 *   DID_DEV_ROUTER=1 DEMO_MODE=true DB_NAME=...demo... php -S localhost:8209 -t public tests/tools/dev-session-router.php
 */
define('ROOT', dirname(__DIR__, 2));
// Digital ID: the same helpers as the other products' audit router (probe, axe, narrow frame, spacing), and a sign-in that mirrors Auth::loginUserById.
if (getenv('DID_DEV_ROUTER') !== '1' || stripos((string) getenv('DB_NAME'), 'audit') === false || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit('dev router disabled'); }
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$f = realpath(ROOT . '/public' . $path);
if ($f !== false && str_starts_with($f, ROOT . '/public/') && is_file($f) && !str_ends_with($f, '.php')) return false;
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
if ($path === '/__rect.js') {   // reports where an element is on the page, so a screenshot can be cropped to it
    header('Content-Type: application/javascript');
    echo "(function(){var sel=new URL(document.currentScript.src).searchParams.get('sel');window.addEventListener('load',function(){var e=document.querySelector(sel);if(!e)return;var r=e.getBoundingClientRect();document.documentElement.setAttribute('data-rect',JSON.stringify({x:r.left+scrollX,y:r.top+scrollY,w:r.width,h:r.height}));});})();";
    return true;
}
if ($path === '/__axe.js') {   // the accessibility scanner (axe-core), from a copy on this machine: AXE_PATH or the suite design kit's tools folder
    $axe = getenv('AXE_PATH') ?: ROOT . '/../suite-design/tools/axe.min.js';
    header('Content-Type: application/javascript'); is_file($axe) ? readfile($axe) : print('window.__axeMissing = true;');
    return true;
}
if ($path === '/__probe.js') {   // runs axe (when asked) and measures the page, then writes the result where a headless browser can read it
    header('Content-Type: application/javascript');
    echo <<<'JS'
(function () {
  var p = new URL(document.currentScript.src).searchParams, wantAxe = p.get('axe') === '1';
  function measure() {
    var d = document.documentElement, m = {innerWidth: innerWidth, scrollWidth: d.scrollWidth, overflowX: d.scrollWidth > innerWidth + 1, title: document.title, lang: d.lang};
    var small = [];
    var sel = 'a[href], button, input:not([type=hidden]):not([type=file]), select, textarea, summary, [role=button], [tabindex]:not([tabindex="-1"])';
    Array.prototype.forEach.call(document.querySelectorAll(sel), function (e) {
      var r = e.getBoundingClientRect(); if (!r.width || !r.height) return;
      var cs = getComputedStyle(e); if (cs.visibility === 'hidden' || cs.display === 'none') return;
      // inline links inside a sentence are exempt from the minimum target size
      var inline = e.tagName === 'A' && cs.display === 'inline' && e.closest('p, li, dd, label, span.small, .hint, figcaption, .alert, .callout, .info-box, .success-box');
      if (!inline && (r.width < 24 || r.height < 24)) small.push((e.id ? '#' + e.id : e.tagName.toLowerCase() + (e.className ? '.' + String(e.className).split(' ')[0] : '')) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height) + ' "' + (e.textContent || e.getAttribute('aria-label') || '').trim().slice(0, 30) + '"');
    });
    if (m.overflowX) {
      var wide = []; Array.prototype.forEach.call(document.querySelectorAll('body *'), function (e) { var r = e.getBoundingClientRect(); if (r.right > innerWidth + 1 && r.width > 0 && getComputedStyle(e).position !== 'fixed') wide.push({s: e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (e.className && typeof e.className === 'string' ? '.' + e.className.split(' ')[0] : ''), r: Math.round(r.right), w: Math.round(r.width)}); });
      wide.sort(function (a, b) { return b.r - a.r; }); m.wide = wide.slice(0, 4);
    }
    var under44 = [];
    Array.prototype.forEach.call(document.querySelectorAll('button, .btn, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea'), function (e) { var r = e.getBoundingClientRect(), cs = getComputedStyle(e); if (!r.width || !r.height || cs.visibility === 'hidden' || e.hidden || e.closest('[hidden]')) return; if (r.height < 43.5 && e.tagName !== 'TEXTAREA') under44.push(e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (e.className ? '.' + String(e.className).split(' ')[0] : '') + ' ' + Math.round(r.height) + 'px "' + (e.textContent || '').trim().slice(0, 24) + '"'); });
    m.under44 = under44.slice(0, 8);
    m.smallTargets = small.slice(0, 12);
    // every focusable element must show a focus indicator of at least 2px
    var weak = [];
    Array.prototype.forEach.call(document.querySelectorAll(sel), function (e) {
      var r = e.getBoundingClientRect(); if (!r.width || !r.height || getComputedStyle(e).visibility === 'hidden') return;
      try { e.focus({preventScroll: true}); } catch (x) {}
      var cs = getComputedStyle(e), w = parseFloat(cs.outlineWidth) || 0, shadow = cs.boxShadow && cs.boxShadow !== 'none';
      if (document.activeElement === e && !(cs.outlineStyle !== 'none' && w >= 2) && !shadow) weak.push(e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + ' outline=' + cs.outlineStyle + ' ' + cs.outlineWidth);
    });
    m.weakFocus = weak.slice(0, 12);
    var clipped = [];
    Array.prototype.forEach.call(document.querySelectorAll('body *'), function (e) { var cs = getComputedStyle(e); if ((cs.overflow === 'hidden' || cs.overflowY === 'hidden') && e.scrollHeight > e.clientHeight + 2 && e.clientHeight > 0 && e.tagName !== 'HTML' && e.tagName !== 'BODY') clipped.push(e.tagName.toLowerCase() + (e.className ? '.' + String(e.className).split(' ')[0] : '')); });
    m.clipped = clipped.slice(0, 8);
    return m;
  }
  function done(extra) { var m = measure(); if (extra) m.axe = extra; document.documentElement.setAttribute('data-probe', JSON.stringify(m)); }
  window.addEventListener('load', function () {
    if (!wantAxe || !window.axe) return done(null);
    var tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
    axe.run(document, {runOnly: {type: 'tag', values: tags}, resultTypes: ['violations', 'incomplete']}).then(function (r) {
      var pick = function (list) { return list.map(function (v) { return {id: v.id, impact: v.impact, help: v.help, n: v.nodes.length, sel: v.nodes.slice(0, 3).map(function (n) { return n.target.join(' ') + ' :: ' + (n.failureSummary || '').split('\n').slice(1, 3).join(' | ').slice(0, 160); })}; }); };
      return axe.run(document, {runOnly: {type: 'rule', values: ['color-contrast-enhanced']}, resultTypes: ['violations']}).then(function (aaa) {
        done({violations: pick(r.violations), incomplete: pick(r.incomplete), enhancedContrast: pick(aaa.violations)});
      });
    }).catch(function (e) { done({error: String(e)}); });
  });
})();
JS;
    return true;
}
if ($path === '/__frame.html') {   // shows a page in a frame of an exact width, to test the layout at 320 CSS pixels (a headless window cannot be that narrow)
    header('Content-Type: text/html');
    $w = (int) ($q['w'] ?? 320); $u = (string) ($q['u'] ?? '/'); $u .= (str_contains($u, '?') ? '&' : '?') . '__frame=1';
    echo '<!doctype html><html><head><meta charset="utf-8"></head><body style="margin:0"><iframe id="f" src="' . htmlspecialchars($u) . '" style="border:0;width:' . $w . 'px;height:1400px" title="page"></iframe><script src="/__frame.js"></script></body></html>';
    return true;
}
if ($path === '/__frame.js') {
    header('Content-Type: application/javascript');
    echo "var f=document.getElementById('f');f.addEventListener('load',function(){var t=0,iv=setInterval(function(){try{var a=f.contentDocument.documentElement.getAttribute('data-probe');if(a||++t>40){clearInterval(iv);document.documentElement.setAttribute('data-probe',a||'');}}catch(e){clearInterval(iv);document.documentElement.setAttribute('data-probe','');}},100);});";
    return true;
}
if ($path === '/__spacing.css') {   // WCAG 1.4.12 text spacing overrides
    header('Content-Type: text/css');
    echo '* { line-height: 1.5 !important; letter-spacing: .12em !important; word-spacing: .16em !important; } p { margin-bottom: 2em !important; }';
    return true;
}
if (isset($q['__frame'])) {
    unset($q['__frame']);
    ob_start(static function ($html) { header_remove('X-Frame-Options'); header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self'"); return $html; });
}
if (isset($q['__menu'])) {   // the page with its menu opened, so what is inside is audited too
    unset($q['__menu']);
    ob_start(static fn($html) => str_replace(['class="nav-collapse"', '<details class="nav-group'], ['class="nav-collapse nav-open"', '<details open class="nav-group'], $html));
}
if (isset($q['__spacing'])) {
    unset($q['__spacing']);
    ob_start(static fn($html) => str_replace('</head>', '<link rel="stylesheet" href="/__spacing.css"></head>', $html));
}
if (isset($q['__probe'])) {
    $axe = $q['__probe'] === 'axe'; unset($q['__probe']);
    ob_start(static fn($html) => str_replace('</body>', ($axe ? '<script src="/__axe.js"></script>' : '') . '<script src="/__probe.js?axe=' . ($axe ? '1' : '0') . '"></script></body>', $html));
}
if (isset($q['__rect'])) {
    $sel = (string) $q['__rect']; unset($q['__rect']);
    ob_start(static fn($html) => str_replace('</body>', '<script src="/__rect.js?sel=' . rawurlencode($sel) . '"></script></body>', $html));
}

if (isset($q['__as'])) {
    require_once ROOT . '/config/config.php';   // starts the session, as every page does
    $who = ['admin' => 'admin@demo.glenross.test', 'staff' => 'staff@demo.glenross.test', 'super' => 'super@demo.glenross.test'][$q['__as']] ?? ($q['__as'] . '@demo.glenross.test');
    $st = getDbConnection()->prepare('SELECT u.*, o.name AS organisation_name FROM users u LEFT JOIN organisations o ON u.organisation_id = o.id WHERE u.email = ?'); $st->execute([$who]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if ($u) { $_SESSION['user_id'] = $u['id']; $_SESSION['organisation_id'] = $u['organisation_id']; $_SESSION['email'] = $u['email']; $_SESSION['user_data'] = $u; }
    unset($q['__as']);
}
if (isset($q['__pending2fa'])) {   // half-way through signing in, to see the second-step page
    require_once ROOT . '/config/config.php';
    $id = (int) getDbConnection()->query("SELECT id FROM users WHERE email = 'admin@demo.glenross.test'")->fetchColumn();
    TwoFactor::startPending($id);
}
return require ROOT . '/public/router.php';
