#!/usr/bin/env python3
"""Accessibility and layout audit of every kind of page, as every role, at a normal width and at 320 CSS pixels (400% zoom),
with the WCAG 2.2 AA rules of axe-core, best-practice rules, the enhanced (AAA) contrast rule, target sizes, focus indicators,
horizontal scrolling, and text-spacing overrides. Needs a local copy of axe-core (AXE_PATH, default ../suite-design/tools/axe.min.js) and Chrome.
No automation library: it drives headless Chrome directly and reads the result the page writes about itself.
    python3 tests/tools/a11y_audit.py            # the whole matrix
    python3 tests/tools/a11y_audit.py --quick    # one width
    ONLY=check-in python3 tests/tools/a11y_audit.py   # only pages whose address contains this
Runs the demonstration, then the same signed-in pages as a REAL installation (DEMO_MODE=false). Exit status 1 when anything fails AA."""
import html, json, os, re, subprocess, sys, time, urllib.parse, urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
env_file = {k.strip(): v.strip().strip('"\'') for k, v in (l.split('=', 1) for l in open(os.path.join(ROOT, '.env')) if '=' in l and not l.lstrip().startswith('#'))}
DB = 'digitalid_audit_demo'
ENV = {k: v for k, v in os.environ.items() if not re.match(r'(DB_|APP_|DEMO_|SMTP_|MAIL_|USE_STAFF|STAFF_|CONTACT_)', k)}
ENV.update({'DB_HOST': env_file.get('DB_HOST', 'localhost'), 'DB_USER': env_file.get('DB_USER', ''), 'DB_PASS': env_file.get('DB_PASS', ''), 'DB_NAME': DB, 'DEMO_MODE': 'true',
            'DID_DEV_ROUTER': '1', 'APP_URL': 'http://localhost:8219', 'APP_ENV': 'development', 'MAIL_TRANSPORT': 'log'})
for k in ('TEST_DB_HOST', 'TEST_DB_USER', 'TEST_DB_PASS'):
    if os.environ.get(k): ENV['DB_' + k[8:]] = os.environ[k]
BASE = 'http://localhost:8219'
QUICK = '--quick' in sys.argv

def php(code, env=None): return subprocess.run(['php', '-r', 'require "config/config.php"; ' + code], cwd=ROOT, env=env or ENV, capture_output=True, text=True).stdout.strip()

def pages(i):
    """(who, path). Every page of the product, as the roles that can open it."""
    g = [(None, x) for x in ['/login.php', '/login.php?__pending2fa=1', '/login-2fa.php?__pending2fa=1', '/login-link.php?t=' + 'a' * 64, '/privacy-policy.php', '/terms-of-service.php', '/security.php', '/install.php',
                             '/verify.php', '/verify.php?token=' + 'b' * 40, '/photo-guidelines.php', '/no-such-page.php']]
    staff = [('staff', x) for x in ['/id-card.php', '/upload-photo.php', '/two-step.php', '/check-in.php', '/photo-guidelines.php']]
    admin = [('admin', x) for x in ['/id-card.php', '/two-step.php', '/admin/employees.php', '/admin/employees-edit.php?id=' + i['emp'], '/admin/employees-edit.php?id=' + i['emp_photo'], '/admin/photo-approvals.php',
                                    '/admin/verification-logs.php', '/admin/organisational-structure.php', '/admin/reference-settings.php', '/admin/import-export.php',
                                    '/admin/users-import.php', '/admin/check-in-sessions.php', '/admin/check-in-sessions.php?id=' + i['session'], '/admin/two-step.php', '/admin/care-core-settings.php',
                                    '/admin/entra-settings.php', '/admin/microsoft-365-settings.php', '/admin/staff-service-settings.php', '/check-in-qr.php?session_id=' + i['session']]]
    sup = [('super', x) for x in ['/admin/organisations.php', '/admin/users.php']]
    return g + staff + admin + sup

REFUSED = {(None, '/no-such-page.php'), ('staff', '/admin/employees.php'), (None, '/index.php'), ('admin', '/admin/organisations.php'), ('admin', '/admin/entra-settings.php'),
           ('admin', '/admin/microsoft-365-settings.php'), ('admin', '/admin/staff-service-settings.php')}   # meant to refuse, to show another page, or switched off

PREPARE = r"""$db = getDbConnection(); $pw = password_hash('DemoPass2026!', PASSWORD_DEFAULT);
if (!$db->query("SELECT 1 FROM users WHERE email = 'super@demo.glenross.test'")->fetchColumn()) {
  $db->prepare("INSERT INTO users (organisation_id, email, password_hash, first_name, last_name, is_active, email_verified) VALUES (NULL, 'super@demo.glenross.test', ?, 'Sue', 'Perry', 1, 1)")->execute([$pw]);
  $db->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, 1)")->execute([$db->lastInsertId()]);
}
$emp = (int) $db->query("SELECT e.id FROM employees e JOIN users u ON u.id = e.user_id WHERE u.email = 'staff@demo.glenross.test'")->fetchColumn();
$other = (int) $db->query("SELECT id FROM employees WHERE id <> $emp ORDER BY id LIMIT 1")->fetchColumn();
$db->prepare("UPDATE employees SET photo_approval_status = 'pending', photo_pending_path = 'uploads/employees/pending/none.jpg' WHERE id = ?")->execute([$other]);
echo json_encode(['emp' => (string) $emp, 'emp_photo' => (string) $other, 'session' => (string) $db->query("SELECT id FROM check_in_sessions ORDER BY id LIMIT 1")->fetchColumn()]);"""

def run(role, path, width, spacing=False):
    q = []
    if role: q.append('__as=' + role)
    q.append('__probe=axe')
    if spacing: q.append('__spacing=1')
    url = BASE + path + ('&' if '?' in path else '?') + '&'.join(q)
    if width < 500:   # a headless window cannot be narrower than 500, so the page is shown in a frame of the exact width
        url = BASE + '/__frame.html?w=%d&u=%s' % (width, urllib.parse.quote(url, safe=''))
    out = subprocess.run([CHROME, '--headless=new', '--disable-gpu', '--force-prefers-reduced-motion', '--window-size=%d,1400' % max(width, 500), '--virtual-time-budget=9000', '--dump-dom', url], capture_output=True, text=True, timeout=90).stdout
    m = re.search(r'data-probe="([^"]*)"', out)
    if not m or not m.group(1): return None
    return json.loads(html.unescape(m.group(1)))


def main():
    subprocess.run(['php', '-r', '$h = explode(":", getenv("DB_HOST")); (new PDO("mysql:host=" . ($h[0] === "localhost" ? "127.0.0.1" : $h[0]) . ";port=" . ($h[1] ?? 3306), getenv("DB_USER"), getenv("DB_PASS")))->exec("CREATE DATABASE IF NOT EXISTS `' + DB + '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");'], env=ENV, check=True)
    r = subprocess.run(['php', 'scripts/demo-reset.php'], cwd=ROOT, env=ENV, capture_output=True, text=True)
    if r.returncode != 0: print(r.stdout[-600:], r.stderr[-600:]); sys.exit(2)
    out = subprocess.run(['php', '-r', 'require "config/config.php"; ' + PREPARE], cwd=ROOT, env=ENV, capture_output=True, text=True)
    try: ids = json.loads(out.stdout.strip().split('\n')[-1])
    except Exception: print('could not prepare the pages:', out.stdout[-600:], out.stderr[-600:]); sys.exit(2)
    fails = 0; aaa = {}; notes = []; total = 0
    # Twice: as the demonstration, then as a REAL installation (no demo sign-in buttons, no sales pages; the signed-in screens differ a little).
    for label, env in (('demo', ENV), ('real', {**ENV, 'DEMO_MODE': 'false', 'APP_ENV': 'development'})):
      srv = subprocess.Popen(['php', '-S', 'localhost:8219', '-t', 'public', 'tests/tools/dev-session-router.php'], cwd=ROOT, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
      try:
          for _ in range(40):
              try: urllib.request.urlopen(BASE + '/login.php', timeout=2); break
              except Exception: time.sleep(.25)
          todo = pages(ids) + ([(None, '/index.php'), ('admin', '/index.php')] if label == 'demo' else [])
          widths = [1280] if QUICK else [1280, 320]
          for role, path in [x for x in todo if not os.environ.get('ONLY') or os.environ['ONLY'] in x[1]]:
              for w in widths:
                  for spacing in ([False] if QUICK or w == 1280 else [False, True]):
                      res = run(role, path, w, spacing)
                      total += 1
                      tag = f"{label} {role or 'guest':6} {path[:58]:58} {w}px{' +spacing' if spacing else ''}"
                      if res is None: print('NO RESULT ', tag); fails += 1; continue
                      ax = res.get('axe') or {}
                      v = ax.get('violations', []); problems = []
                      title = res.get('title', '')
                      if re.search(r'(?i)fatal|warning:|exception', title): problems.append('PHP error in the page: ' + repr(title))
                      for x in v: problems.append(f"{x['impact']} {x['id']} x{x['n']}: " + ' || '.join(x['sel'][:2]))
                      if res.get('overflowX') and w <= 320: problems.append(f"horizontal scroll: page is {res['scrollWidth']}px wide in a {res['innerWidth']}px frame; widest: " + ', '.join(f"{x['s']} to {x['r']}px" for x in res.get('wide', [])))
                      for t in res.get('smallTargets', []): problems.append('target smaller than 24x24 CSS px: ' + t)
                      for t in res.get('under44', []): problems.append('button or field shorter than 44px (AAA target size): ' + t)
                      for t in res.get('weakFocus', []): problems.append('focus indicator under 2px: ' + t)
                      for t in res.get('clipped', []):
                          if 'sr-only' not in t and 'dh-pass__screen' not in t: problems.append('text clipped: ' + t)
                      if not res.get('lang'): problems.append('no page language')
                      if ax.get('error'): problems.append('axe error ' + ax['error'])
                      if label == 'real' and re.search(r'(?i)demonstration', title): problems.append('the real site calls itself a demonstration')
                      for x in ax.get('enhancedContrast', []): aaa.setdefault(path, (x['n'], x['sel'][:2]))
                      for x in ax.get('incomplete', []):
                          if x['id'] not in ('color-contrast',): notes.append(f"{tag}: needs a human look: {x['id']} x{x['n']}")
                      if problems:
                          fails += 1; print('FAIL ', tag, '  title:', title[:50])
                          for pr in problems[:8]: print('        ', pr)
                      else: print('ok   ', tag)
      finally:
        srv.terminate(); srv.wait()
    print(f'\n{total} page checks, {fails} with problems')
    if aaa:
        print(f'\nEnhanced (AAA 7:1) text contrast not met on {len(aaa)} page/rule combinations; first few:')
        for k, (n, sel) in list(aaa.items()): print('   ', k, 'x', n, ' || '.join(sel))
    if notes:
        print('\nNeeds a human look (axe could not decide):'); [print('   ', n) for n in sorted(set(notes))[:12]]
    sys.exit(1 if fails else 0)

if __name__ == '__main__': main()
