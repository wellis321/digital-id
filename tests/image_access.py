#!/usr/bin/env python3
"""Who may fetch a stored photograph, signature or logo. Uses the local demo database (never the live one):
   DB_NAME=digitalid_review_demo DEMO_MODE=true php scripts/demo-reset.php   then   python3 tests/image_access.py"""
import base64, html, json, os, re, subprocess, sys, time, urllib.parse, urllib.request, urllib.error

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PORT = 8994; BASE = f'http://localhost:{PORT}'
ENV = dict(os.environ, DB_NAME='digitalid_review_demo', DEMO_MODE='true', APP_URL=BASE, DEMO_CARE_CORE_URL='', DEMO_LINK_TOKEN='', USE_STAFF_SERVICE='true', STAFF_SERVICE_URL='http://127.0.0.1:9', STAFF_SERVICE_API_KEY='not-a-real-key')
PNG = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15'
FILES = {k: f'uploads/{v}' for k, v in {
    'photo': 'employees/zz_test_photo.png', 'pending': 'employees/pending/zz_test_pending.png', 'sign': 'employees/zz_test_signature.png',
    'logo': 'organisations/zz_test_logo.png', 'otherlogo': 'organisations/zz_test_other_logo.png', 'loose': 'employees/zz_test_loose.png'}.items()}
passed = failed = 0
def check(c, what):
    global passed, failed
    if c: passed += 1; print('ok   ' + what)
    else: failed += 1; print('FAIL ' + what)
def php(code):
    r = subprocess.run(['php', '-d', 'display_errors=0', '-r', 'require "config/config.php"; $db = getDbConnection(); ' + code], cwd=ROOT, env=ENV, capture_output=True, text=True)
    if r.returncode: sys.exit('php failed: ' + r.stdout + r.stderr)
    return r.stdout.strip()

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
class Client:
    def __init__(self): self.sid = None; self.op = urllib.request.build_opener(NoRedirect)   # the cookie is marked Secure: keep it by hand
    def req(self, path, data=None):
        body = urllib.parse.urlencode(data).encode() if data is not None else None
        hd = {'User-Agent': BROWSER, **({'Content-Type': 'application/x-www-form-urlencoded'} if body else {}), **({'Cookie': 'PHPSESSID=' + self.sid} if self.sid else {})}
        try: x = self.op.open(urllib.request.Request(BASE + path, data=body, headers=hd)); code, raw, hs = x.status, x.read(), x.headers
        except urllib.error.HTTPError as e: code, raw, hs = e.code, e.read(), e.headers
        for c in hs.get_all('Set-Cookie') or []:
            m = re.match(r'PHPSESSID=([^;]+)', c)
            if m: self.sid = m.group(1)
        return code, raw, hs
    def image(self, path, extra=''):
        s, raw, hs = self.req('/view-image.php?path=' + urllib.parse.quote(path, safe='') + extra)
        return 200 if s == 200 and raw == PNG and hs.get('Content-Type') == 'image/png' else (s if s != 200 else 'wrong content')
    def sign_in(self, email):
        _, b, _ = self.req('/login.php'); m = re.search(rb'name="([a-z_]*csrf[a-z_]*)" value="([^"]+)"', b)
        s, b, h = self.req('/login.php', {m.group(1).decode(): m.group(2).decode(), 'email': email, 'password': 'DemoPass2026!'})
        if s != 302 or 'login' in h.get('Location', ''): sys.exit(f'could not sign in as {email}: {s}')
        return self

subprocess.run(['php', 'scripts/demo-reset.php'], cwd=ROOT, env=ENV, check=True, capture_output=True)
for p in FILES.values():
    os.makedirs(os.path.dirname(os.path.join(ROOT, p)), exist_ok=True)
    with open(os.path.join(ROOT, p), 'wb') as f: f.write(PNG)
setup = php(r'''
CareCore::ensureSchema(); $f = json_decode(%s, true);
$emp = $db->query("SELECT e.id FROM employees e JOIN users u ON u.id = e.user_id WHERE u.email = 'staff@demo.glenross.test'")->fetchColumn();
$db->prepare("UPDATE employees SET photo_path = ?, photo_pending_path = ?, signature_path = ?, photo_approval_status = 'approved', staff_service_person_id = 1, staff_service_photo_url = 'https://staff.example.test/p.png' WHERE id = ?")->execute([$f['photo'], $f['pending'], $f['sign'], $emp]);
$db->prepare("UPDATE organisations SET logo_path = ? WHERE id = 1")->execute([$f['logo']]);
$db->prepare("INSERT INTO organisations (id, name, domain, seats_allocated, seats_used, reference_prefix, logo_path) VALUES (2, 'Another Provider', 'other.test', 5, 1, 'OTH', ?)")->execute([$f['otherlogo']]);
foreach ([[2, 'admin@other.test', 'organisation_admin'], [1, 'platform@demo.glenross.test', 'superadmin']] as [$o, $e, $r]) {
  $db->prepare("INSERT INTO users (organisation_id, email, password_hash, first_name, last_name, is_active, email_verified) VALUES (?,?,?,'Test','Person',1,1)")->execute([$o, $e, password_hash('DemoPass2026!', PASSWORD_DEFAULT)]);
  $id = (int) $db->lastInsertId(); $db->prepare("INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE name = ?")->execute([$id, $r]); }
$s = $db->prepare("SELECT qr_token FROM digital_id_cards WHERE employee_id = ?"); $s->execute([$emp]);
echo json_encode([$emp, $s->fetchColumn()]);
''' % ("'" + json.dumps(FILES).replace('\\', '') + "'"))
emp, token = json.loads(setup)

def link(path): return php(f'echo (string) ImageAccess::link("{path}");')
def signed(path, until): return php(f'echo CareCore::signature("image|{path}|{until}");')

srv = subprocess.Popen(['php', '-S', f'localhost:{PORT}', '-t', 'public', 'public/router.php'], cwd=ROOT, env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for _ in range(40):
        try: urllib.request.urlopen(BASE + '/login.php', timeout=2); break
        except Exception: time.sleep(0.25)
    nobody = Client(); owner = Client().sign_in('staff@demo.glenross.test'); colleague = Client().sign_in('isla.grant@demo.glenross.test')
    admin = Client().sign_in('admin@demo.glenross.test'); outsider = Client().sign_in('admin@other.test'); platform = Client().sign_in('platform@demo.glenross.test')
    mine = ('photo', 'pending', 'sign')
    for k in FILES: check(nobody.image(FILES[k]) == 404, f'signed out cannot fetch the {k}')
    for k in mine: check(owner.image(FILES[k]) == 200, f'a person can fetch their own {k}')
    for k in mine: check(colleague.image(FILES[k]) == 404, f'a colleague cannot fetch someone else\'s {k}')
    for k in mine: check(admin.image(FILES[k]) == 200, f'the organisation administrator can fetch the {k}')
    for k in mine + ('logo',): check(outsider.image(FILES[k]) == 404, f'another organisation\'s administrator cannot fetch the {k}')
    check(colleague.image(FILES['logo']) == 200 and owner.image(FILES['logo']) == 200, 'staff can see their own organisation\'s logo')
    check(colleague.image(FILES['otherlogo']) == 404, 'staff cannot see another organisation\'s logo')
    check(outsider.image(FILES['otherlogo']) == 200, 'the other organisation sees its own logo')
    check(platform.image(FILES['photo']) == 200 and platform.image(FILES['otherlogo']) == 200, 'the platform administrator can see any')
    check(admin.image(FILES['loose']) == 404, 'a file no record points at is shown to nobody in an organisation')

    for p in ['../config/config.php', 'uploads/../.env', 'uploads/../config/config.php', '.env', 'uploads/.gitkeep', 'uploads', '', 'uploads/employees/none.png']:
        check(platform.image(p) == 404 and nobody.image(p) == 404, f'nothing but an uploaded image: {p!r}')
    check(nobody.req('/view-image.php?path[]=x')[0] == 404 and nobody.req('/view-image.php')[0] == 404, 'a missing or odd path is simply not found')
    check(nobody.image('uploads/organisations/../employees/zz_test_photo.png') == 404 and colleague.image('uploads/organisations/../employees/zz_test_photo.png') == 404, 'a roundabout path gets no further')

    q = urllib.parse.urlsplit(link(FILES['photo'])); good = dict(urllib.parse.parse_qsl(q.query))
    def tail(until, sig): return f'&until={until}&sig={sig}'
    check(nobody.image(good['path'], tail(good['until'], good['sig'])) == 200, 'a link made after a verification works without signing in')
    check(0 < int(good['until']) - time.time() <= 600, 'the link lasts ten minutes at most')
    check(nobody.image(good['path'], tail(good['until'], '0' * 64)) == 404, 'an altered signature is refused')
    check(nobody.image(good['path'], tail(int(good['until']) + 60, good['sig'])) == 404, 'a stretched expiry is refused')
    check(nobody.image(FILES['sign'], tail(good['until'], good['sig'])) == 404, 'a signature cannot be moved to another file')
    past = int(time.time()) - 5; check(nobody.image(FILES['photo'], tail(past, signed(FILES['photo'], past))) == 404, 'an expired link is refused')
    far = int(time.time()) + 86400; check(nobody.image(FILES['photo'], tail(far, signed(FILES['photo'], far))) == 404, 'a link longer than the limit is refused')
    check(link(FILES['pending']) == '', 'no link is made for a photograph awaiting approval')
    soon = int(time.time()) + 300; check(nobody.image(FILES['pending'], tail(soon, signed(FILES['pending'], soon))) == 404, 'and a forged-in-house one would still be refused')

    check(bool(token), 'the person has a card to verify')
    s, page, _ = Client().req('/verify.php?token=' + urllib.parse.quote(token or ''))
    srcs = [html.unescape(m) for m in re.findall(r'<img src="([^"]*view-image[^"]*)"', page.decode('utf-8', 'replace'))]
    check(s == 200 and b'Verification Successful' in page and len(srcs) == 2, f'a QR check shows the photograph and logo ({len(srcs)} pictures)')
    got = [Client().req(u[len(BASE):] if u.startswith(BASE) else '/' + u.lstrip('/'))[1] == PNG for u in srcs]
    check(len(got) == 2 and all(got), 'and the person checking, who is not signed in, can load both')
    s, page, _ = Client().req('/verify.php?token=not-a-real-token')
    check(b'view-image' not in page and b'Verification Successful' not in page, 'a failed check gives no picture links')

    proxy = f'/api/proxy-image.php?employee_id={emp}&type=photo'
    check(nobody.req(proxy)[0] in (302, 401, 403), 'the Staff Service proxy needs a sign-in')
    check(colleague.req(proxy)[0] == 404 and outsider.req(proxy)[0] == 404, 'the proxy refuses a colleague and another organisation')
    check(owner.req(proxy)[0] == 403 and admin.req(proxy)[0] == 403, 'the owner and administrator get past it (403 here only because Staff Service is not set up)')

    php(f'$db->exec("UPDATE employees SET photo_approval_status = \'pending\' WHERE id = {int(emp)}");')
    s, page, _ = admin.req(f'/admin/employees-edit.php?id={emp}')
    check(s == 200 and b'view-image.php?path=uploads%2Femployees%2Fpending' in page, 'the staff edit page shows a waiting photograph through the checked route')
finally:
    srv.terminate(); srv.wait()
    for p in FILES.values():
        if os.path.exists(os.path.join(ROOT, p)): os.remove(os.path.join(ROOT, p))
print(f'\n{passed} passed, {failed} failed'); sys.exit(1 if failed else 0)
