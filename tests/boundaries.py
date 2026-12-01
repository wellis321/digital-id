#!/usr/bin/env python3
"""What one organisation, or one member of staff, must not be able to do to another; and the sign-in and upload rules. Runs the pages as a real
installation against the local demo database (never the live one; it rebuilds it):
   python3 tests/boundaries.py"""
import json, os, re, struct, subprocess, sys, time, urllib.parse, urllib.request, urllib.error, uuid, zlib

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PORT = 8996; BASE = f'http://localhost:{PORT}'; PW = 'DemoPass2026!'
COMMON = dict(os.environ, DB_NAME='digitalid_review_demo', APP_URL=BASE, DEMO_CARE_CORE_URL='', DEMO_LINK_TOKEN='', USE_STAFF_SERVICE='false', MAIL_TRANSPORT='log')
ENV = dict(COMMON, DEMO_MODE='false', APP_ENV='production')
BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15'
passed = failed = 0
def check(c, what):
    global passed, failed
    if c: passed += 1; print('ok   ' + what)
    else: failed += 1; print('FAIL ' + what)
def php(code):
    r = subprocess.run(['php', '-d', 'display_errors=0', '-r', 'require "config/config.php"; $db = getDbConnection(); ' + code], cwd=ROOT, env=ENV, capture_output=True, text=True)
    if r.returncode: sys.exit('php failed: ' + r.stdout + r.stderr)
    return r.stdout.strip()
def val(sql): return php(f'echo json_encode($db->query("{sql}")->fetchColumn());').strip('"')

def png(w=320, h=320):
    chunk = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d))
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress((b'\x00' + b'\x77' * (w * 3)) * h)) + chunk(b'IEND', b'')

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
class Client:
    def __init__(self): self.sid = None; self.token = ''; self.op = urllib.request.build_opener(NoRedirect)   # the cookie is marked Secure: keep it by hand
    def req(self, path, data=None, method=None, headers=None, raw=None):
        body = raw if raw is not None else (urllib.parse.urlencode(data).encode() if data is not None else None)
        hd = {'User-Agent': BROWSER, **({'Content-Type': 'application/x-www-form-urlencoded'} if data is not None else {}), **({'Cookie': 'PHPSESSID=' + self.sid} if self.sid else {}), **(headers or {})}
        try: x = self.op.open(urllib.request.Request(BASE + path, data=body, headers=hd, method=method)); code, out, hs = x.status, x.read(), x.headers
        except urllib.error.HTTPError as e: code, out, hs = e.code, e.read(), e.headers
        for c in hs.get_all('Set-Cookie') or []:
            m = re.match(r'PHPSESSID=([^;]+)', c)
            if m and m.group(1) != 'deleted': self.sid = m.group(1)
        return code, out.decode('utf-8', 'replace'), hs
    def post(self, path, data): return self.req(path, {'csrf_token': self.token, **data})
    def upload(self, path, fields, field, filename, content, ctype):
        b = uuid.uuid4().hex; parts = []
        for k, v in {'csrf_token': self.token, **fields}.items(): parts.append(f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
        parts.append(f'--{b}\r\nContent-Disposition: form-data; name="{field}"; filename="{filename}"\r\nContent-Type: {ctype}\r\n\r\n'.encode() + content + b'\r\n'); parts.append(f'--{b}--\r\n'.encode())
        return self.req(path, raw=b''.join(parts), headers={'Content-Type': 'multipart/form-data; boundary=' + b})
    def token_from(self, path):
        _, b, _ = self.req(path); m = re.search(r'name="csrf_token" value="([^"]+)"', b); self.token = m.group(1) if m else ''
    def sign_in(self, email):
        self.token_from('/login.php'); self.before = self.sid
        s, _, h = self.post('/login.php', {'email': email, 'password': PW})
        if s != 302 or 'login' in h.get('Location', ''): sys.exit(f'could not sign in as {email}: {s}')
        self.token_from('/two-step.php'); return self
    def api(self, data, **kw):
        s, b, _ = self.req('/api/check-in.php', data, **kw)
        try: return s, json.loads(b)
        except ValueError: return s, {}

subprocess.run(['php', 'scripts/demo-reset.php'], cwd=ROOT, env=dict(COMMON, DEMO_MODE='true'), check=True, capture_output=True)
ids = json.loads(php(r'''
CareCore::ensureSchema(); require_once SRC_PATH . "/classes/CheckInSession.php";
$db->exec("INSERT INTO organisations (id, name, domain, seats_allocated, seats_used, reference_prefix) VALUES (2, 'Another Provider', 'other.test', 20, 2, 'OTH')");
foreach ([1, 2] as $o) foreach (array_keys(Features::ALL) as $f) Features::set($o, $f, true);   // the optional parts, switched on to be tested
$mk = function (int $org, string $email, string $role, ?string $ref) use ($db) {
  $db->prepare("INSERT INTO users (organisation_id, email, password_hash, first_name, last_name, is_active, email_verified) VALUES (?,?,?,'Test',?,1,1)")->execute([$org, $email, password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT), strstr($email, '@', true)]);
  $u = (int) $db->lastInsertId(); $db->prepare("INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE name = ?")->execute([$u, $role]); $e = 0;
  if ($ref) { $db->prepare("INSERT INTO employees (user_id, organisation_id, employee_reference, display_reference, employee_number, is_active, photo_approval_status) VALUES (?,?,?,?,?,1,'none')")->execute([$u, $org, $ref, $ref, $ref]); $e = (int) $db->lastInsertId(); }
  return [$u, $e]; };
[$adm2] = $mk(2, 'boss@other.test', 'organisation_admin', null); [$u2, $e2] = $mk(2, 'worker@other.test', 'staff', 'OTH001'); [$u2b] = $mk(2, 'spare@other.test', 'staff', null); [$spare] = $mk(1, 'spare@demo.glenross.test', 'staff', null);
[, $e2c] = $mk(2, 'other.worker@other.test', 'staff', 'OTH002');   // not checked in: someone an outsider might try to check in
$one = fn(string $q) => (int) $db->query($q)->fetchColumn();
$admin = $one("SELECT id FROM users WHERE email = 'admin@demo.glenross.test'");
$me = $db->query("SELECT e.id, e.employee_reference FROM employees e JOIN users u ON u.id = e.user_id WHERE u.email = 'staff@demo.glenross.test'")->fetch();
$mate = $db->query("SELECT e.id, e.employee_reference FROM employees e JOIN users u ON u.id = e.user_id WHERE u.email = 'isla.grant@demo.glenross.test'")->fetch();
$s1 = CheckInSession::create(1, 'Our drill', 'fire_drill', $admin)['id']; $s2 = CheckInSession::create(2, 'Their drill', 'fire_drill', $adm2)['id'];
$db->prepare("INSERT INTO check_ins (employee_id, check_in_type, session_id, check_in_method, location_lat, location_lng) VALUES (?, 'fire_drill', ?, 'manual', 57.4778, -4.2247)")->execute([$e2, $s2]); $c2 = (int) $db->lastInsertId();
$db->exec("INSERT INTO organisational_units (organisation_id, name, unit_type, is_active) VALUES (2, 'Their unit', 'Service', 1)"); $unit2 = (int) $db->lastInsertId();
echo json_encode(['e2c' => $e2c, 'u2' => $u2, 'e2' => $e2, 'u2b' => $u2b, 'spare' => $spare, 'me' => (int) $me['id'], 'myref' => $me['employee_reference'], 'mate' => (int) $mate['id'], 'materef' => $mate['employee_reference'],
  's1' => (int) $s1, 's2' => (int) $s2, 'c2' => $c2, 'unit1' => $one("SELECT MIN(id) FROM organisational_units WHERE organisation_id = 1"), 'unit2' => $unit2]);
'''))
I = type('I', (), ids)
open_in = lambda s, e: val(f'SELECT COUNT(*) FROM check_ins WHERE session_id = {s} AND employee_id = {e} AND checked_out_at IS NULL')
ended = lambda s: val(f'SELECT ended_at IS NOT NULL FROM check_in_sessions WHERE id = {s}')
made = []

srv = subprocess.Popen(['php', '-d', 'display_errors=0', '-S', f'localhost:{PORT}', '-t', 'public', 'public/router.php'], cwd=ROOT, env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for _ in range(40):
        try: urllib.request.urlopen(BASE + '/login.php', timeout=2); break
        except Exception: time.sleep(0.25)
    staff = Client().sign_in('staff@demo.glenross.test')
    check(staff.sid != staff.before, 'signing in with a password gives a new session number')
    admin = Client().sign_in('admin@demo.glenross.test')

    print('-- check-ins across organisations')
    theirs = {'session_id': I.s2, 'employee_reference': 'OTH002', 'organisation_id': 2}
    staff.api({'csrf_token': staff.token, **theirs})
    staff.api(None, raw=json.dumps(theirs).encode(), method='POST', headers={'Content-Type': 'application/json'})
    admin.api({'csrf_token': admin.token, **theirs})
    check(str(val(f'SELECT COUNT(*) FROM check_ins WHERE employee_id = {I.e2c}')) == '0', 'nobody can check in another organisation\'s staff')
    for who, c in (('staff', staff), ('an administrator', admin)):
        php(f'$db->exec("UPDATE check_ins SET checked_out_at = NULL WHERE id = {int(I.c2)}");')
        s, b, _ = c.req(f'/api/check-in.php?session_id={I.s2}&employee_id={I.e2}')
        check('57.4778' not in b, f'{who} cannot read another organisation\'s check-in or location')
        c.api(None, raw=f'session_id={I.s2}&employee_id={I.e2}'.encode(), method='DELETE', headers={'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': c.token})
        check(str(open_in(I.s2, I.e2)) == '1', f'{who} cannot check out another organisation\'s staff')
    admin.post('/admin/check-in-sessions.php', {'action': 'end', 'session_id': I.s2})
    check(str(ended(I.s2)) == '0', 'an administrator cannot end another organisation\'s session')
    s, b, _ = admin.post('/api/microsoft-365-sync.php', {'sync_type': 'check_in', 'entity_id': I.c2})
    check(s == 404, 'an administrator cannot send another organisation\'s check-in to their own Microsoft 365')

    print('-- check-ins inside an organisation')
    body = json.dumps({'session_id': I.s1, 'employee_reference': I.myref}).encode()
    for ctype in ('application/json', 'text/plain; application/json'):
        s, _ = staff.api(None, raw=body, method='POST', headers={'Content-Type': ctype})
        check(s == 403 and str(open_in(I.s1, I.me)) == '0', f'a request without the security token is refused ({ctype})')
    staff.api({'csrf_token': staff.token, 'session_id': I.s1, 'employee_reference': I.materef, 'organisation_id': 1})
    check(str(open_in(I.s1, I.mate)) == '0' , 'staff cannot check a colleague in')
    mate_token = php(f'require_once SRC_PATH . "/classes/DigitalID.php"; echo DigitalID::getOrCreateIdCard({I.mate})["qr_token"];')
    staff.api({'csrf_token': staff.token, 'session_id': I.s1, 'token': mate_token})
    check(str(open_in(I.s1, I.mate)) == '0', 'nor with a copy of the colleague\'s code')
    s, page, _ = staff.req(f'/check-in-qr.php?session_id={I.s1}')
    form = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', page.split('id="check-in-form"')[-1].split('</form>')[0]))
    s, r = staff.api(form)
    check('csrf_token' in form and s == 200 and str(open_in(I.s1, I.me)) == '1', 'the QR check-in page works and checks the person in')
    s, r = staff.api(None, raw=f'session_id={I.s1}'.encode(), method='DELETE', headers={'Content-Type': 'application/x-www-form-urlencoded'})
    check(s == 403 and str(open_in(I.s1, I.me)) == '1', 'checking out without the security token is refused')
    s, r = staff.api(None, raw=f'session_id={I.s1}'.encode(), method='DELETE', headers={'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': staff.token})
    check(s == 200 and str(open_in(I.s1, I.me)) == '0', 'staff can check themselves out')
    php(f'$db->exec("UPDATE check_ins SET checked_out_at = CURRENT_TIMESTAMP WHERE session_id = {int(I.s1)}");')
    s, r = admin.api({'csrf_token': admin.token, 'session_id': I.s1, 'employee_reference': I.materef, 'organisation_id': 1})
    check(s == 200 and str(open_in(I.s1, I.mate)) == '1', 'an administrator can check their own staff in')
    s, b, _ = staff.req(f'/api/check-in.php?session_id={I.s1}&employee_id={I.mate}')
    check('"checked_in":true' not in b, 'staff cannot read a colleague\'s check-in')
    s, b, _ = admin.req(f'/api/check-in.php?session_id={I.s1}&employee_id={I.mate}')
    check(s == 200 and '"checked_in":true' in b, 'the administrator can')
    s, b, _ = staff.req(f'/api/check-in-sessions.php?id={I.s1}')
    check('isla.grant@' not in b, 'staff cannot list who attended, with their addresses')
    s, b, _ = admin.req(f'/api/check-in-sessions.php?id={I.s1}')
    check(s == 200 and 'isla.grant@' in b, 'the administrator can')
    admin.post('/admin/check-in-sessions.php', {'action': 'end', 'session_id': I.s1})
    check(str(ended(I.s1)) == '1', 'an administrator can end their own session')

    print('-- staff records and structure')
    admin.post('/admin/employees.php', {'action': 'create', 'user_id': I.u2b, 'employee_number': 'ZZ900', 'display_reference': ''})
    check(str(val(f'SELECT COUNT(*) FROM employees WHERE user_id = {I.u2b}')) == '0', 'another organisation\'s person cannot be made your member of staff')
    admin.post('/admin/employees.php', {'action': 'create', 'user_id': I.spare, 'employee_number': 'ZZ901', 'display_reference': ''})
    check(str(val(f'SELECT COUNT(*) FROM employees WHERE user_id = {I.spare}')) == '1', 'your own person can')
    admin.post('/admin/employees.php', {'action': 'link_staff_service', 'employee_id': I.e2, 'person_id': 4242})
    check(str(val(f'SELECT COALESCE(staff_service_person_id, 0) FROM employees WHERE id = {I.e2}')) == '0', 'another organisation\'s staff record cannot be linked or changed')
    admin.post(f'/admin/organisational-structure/members.php?unit_id={I.unit1}', {'action': 'add', 'user_id': I.u2, 'role': 'member'})
    check(str(val(f'SELECT COUNT(*) FROM organisational_unit_members WHERE user_id = {I.u2}')) == '0', 'another organisation\'s person cannot be added to your unit')
    admin.post(f'/admin/organisational-structure/members.php?unit_id={I.unit1}', {'action': 'add', 'user_id': I.spare, 'role': 'member'})
    check(str(val(f'SELECT COUNT(*) FROM organisational_unit_members WHERE user_id = {I.spare} AND unit_id = {I.unit1}')) == '1', 'your own person can')
    admin.post('/admin/organisational-structure/new.php', {'name': 'Under theirs', 'parent_unit_id': I.unit2})
    admin.post('/admin/organisational-structure/new.php', {'name': 'Their manager', 'manager_user_id': I.u2})
    check(str(val(f'SELECT COUNT(*) FROM organisational_units WHERE organisation_id = 1 AND (parent_unit_id = {I.unit2} OR manager_user_id = {I.u2})')) == '0', 'a new unit cannot sit under another organisation\'s unit or manager')
    admin.post(f'/admin/organisational-structure/edit.php?unit_id={I.unit1}', {'name': 'Renamed', 'parent_unit_id': I.unit2})
    check(str(val(f'SELECT COUNT(*) FROM organisational_units WHERE id = {I.unit1} AND parent_unit_id = {I.unit2}')) == '0', 'nor can an existing one be moved there')
    admin.post(f'/admin/organisational-structure/edit.php?unit_id={I.unit1}', {'name': 'Renamed properly'})
    check(val(f'SELECT name FROM organisational_units WHERE id = {I.unit1}') == 'Renamed properly', 'ordinary edits still save')

    print('-- uploads are named for what they are')
    staff.upload('/upload-photo.php', {'action': 'upload'}, 'photo', 'sneaky.php', png(), 'image/png')
    p = val(f'SELECT photo_pending_path FROM employees WHERE id = {I.me}').replace('\\/', '/'); made.append(p)
    check(p.endswith('.png'), f'a photograph named .php is stored as .png ({os.path.basename(p)})')
    admin.upload(f'/admin/employees-edit.php?id={I.mate}', {'display_reference': I.materef, 'is_active': '1'}, 'photo', 'sneaky.phtml', png(), 'image/png')
    p = val(f'SELECT photo_path FROM employees WHERE id = {I.mate}').replace('\\/', '/'); made.append(p)
    check(p.endswith('.png'), f'the same when an administrator uploads it ({os.path.basename(p)})')
    admin.upload('/admin/reference-settings.php', {'action': 'upload_logo'}, 'logo', 'logo.svg', b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml')
    p = val('SELECT logo_path FROM organisations WHERE id = 1').replace('\\/', '/'); made.append(p)
    check('svg' not in p, 'a drawing file (SVG) is not accepted as a logo')
    admin.upload('/admin/reference-settings.php', {'action': 'upload_logo'}, 'logo', 'logo.html', png(), 'image/png')
    p = val('SELECT logo_path FROM organisations WHERE id = 1').replace('\\/', '/'); made.append(p)
    check(p.endswith('.png'), f'a logo named .html is stored as .png ({os.path.basename(p)})')

    print('-- joining and Microsoft sign-in')
    def register(email):   # the rule underneath: the page itself exists only on the demonstration
        php(f'Auth::register("{email}", "Str0ng!Passw0rd", "New", "Person");')
        return str(val(f"SELECT COUNT(*) FROM users WHERE email = '{email}'"))
    check(Client().req('/register.php')[0] == 404, 'a real installation has no registration page')
    check(register('joiner@other.test') == '1', 'without Care Core, an address at the organisation\'s domain is accepted')
    php('CareCore::set(1, "care_core_url", "https://core.example.test"); CareCore::set(1, "care_core_api_key", "cc_not_a_real_key");')
    check(register('uninvited@demo.glenross.test') == '0', 'when staff come from Care Core, nobody can register themselves')
    if not os.environ.get('SKIP_OUTSIDE'):
        php('$db->exec("UPDATE organisations SET entra_enabled = 1, entra_tenant_id = \'00000000-0000-0000-0000-000000000000\', entra_client_id = \'00000000-0000-0000-0000-000000000000\' WHERE id = 1");')
        c = Client(); s, _, h = c.req('/entra-login.php?org_id=1'); q = dict(urllib.parse.parse_qsl(urllib.parse.urlsplit(h.get('Location', '')).query))
        check(s == 302 and len(q.get('state', '')) >= 32, 'Microsoft sign-in sends a one-time check value')
        s, _, h = c.req('/entra-login.php?org_id=1&code=x&state=not-ours')
        check('entra_state' in h.get('Location', ''), 'and refuses a reply that does not carry it')
        s, _, h = Client().req(f'/entra-login.php?org_id=1&code=x&state={q.get("state")}')
        check('entra_state' in h.get('Location', ''), 'or one brought back by a different browser')

    print('-- the optional parts, switched off')
    php('$db->exec("UPDATE check_in_sessions SET ended_at = NULL WHERE id = ' + str(I.s1) + '");')
    pages = ['/check-in.php', f'/check-in-qr.php?session_id={I.s1}', f'/admin/check-in-sessions.php', '/admin/check-in-sessions/create.php', f'/admin/check-in-sessions/view.php?id={I.s1}', f'/admin/check-in-sessions/export.php?id={I.s1}',
             f'/api/check-in.php?session_id={I.s1}', '/api/check-in-sessions.php', '/admin/entra-settings.php', '/admin/microsoft-365-settings.php', '/api/microsoft-365-sync.php']
    on = {u: admin.req(u)[0] for u in pages}
    check(all(s != 404 for s in on.values()), f'switched on, an administrator reaches every one ({[u for u, s in on.items() if s == 404]})')
    _, home, _ = admin.req('/id-card.php')
    check(all(x in home for x in ('check-in.php', 'admin/check-in-sessions.php', 'admin/entra-settings.php', 'admin/microsoft-365-settings.php')), 'and the menu links to them')
    for f in ('check_ins', 'microsoft'): subprocess.run(['php', 'scripts/features.php', '1', f, 'off'], cwd=ROOT, env=ENV, check=True, capture_output=True)
    off = {u: admin.req(u)[0] for u in pages}
    check(all(s == 404 for s in off.values()), f'switched off, none of them is there ({[u for u, s in off.items() if s != 404]})')
    check(staff.req('/check-in.php')[0] == 404 and staff.req(f'/api/check-in.php?session_id={I.s1}')[0] == 404, 'nor for staff')
    before = val('SELECT COUNT(*) FROM check_ins')
    staff.api({'csrf_token': staff.token, 'session_id': I.s1}); admin.post('/admin/check-in-sessions.php', {'action': 'create', 'session_name': 'Nope', 'session_type': 'fire_drill'}); admin.post('/api/check-in-sessions.php', {'session_name': 'Nope', 'session_type': 'fire_drill'})
    check(val('SELECT COUNT(*) FROM check_ins') == before and str(val("SELECT COUNT(*) FROM check_in_sessions WHERE session_name = 'Nope'")) == '0', 'and nothing can be recorded')
    for who, c in (('an administrator', admin), ('staff', staff)):
        _, home, _ = c.req('/id-card.php')
        check('My ID Card' in home and not any(x in home for x in ('href="/check-in.php', 'admin/check-in-sessions.php', 'admin/entra-settings.php', 'admin/microsoft-365-settings.php')) and not re.search(r'href="[^"]*check-in\.php', home), f'no links to them for {who}')
    s, page, _ = admin.req('/admin/reference-settings.php'); check(s == 200 and 'entra-settings.php' not in page, 'the settings page does not offer Microsoft either')
    s, page, _ = Client().req('/login.php?org_id=1'); check(s == 200 and 'entra-login.php' not in page, 'the sign-in page has no Microsoft button')
    s, _, h = Client().req('/entra-login.php?org_id=1'); check('entra_not_enabled' in h.get('Location', ''), 'and Microsoft sign-in cannot be started by its address')
    answers = php('require_once SRC_PATH . "/classes/Microsoft365Integration.php"; echo json_encode([Microsoft365Integration::triggerPowerAutomate(1, "x", [])["success"], Microsoft365Integration::sendTeamsNotification(1, "x")["success"], Microsoft365Integration::getAccessToken(1)["success"], Microsoft365Integration::syncViaGraphAPI(1, "x")["success"]]);')
    check(answers == '[false,false,false,false]', 'nothing is sent to Microsoft')
    check(admin.req('/admin/employees.php')[0] == 200 and staff.req('/id-card.php')[0] == 200, 'everything else carries on')
    s, _, h = Client().req('/check-in.php'); check(s == 302 and 'login' in h.get('Location', ''), 'someone signed out is still sent to sign in')
    other = Client().sign_in('boss@other.test'); check(other.req('/admin/check-in-sessions.php')[0] == 200, 'switching one organisation off leaves another on')
    php('$db->exec("DELETE FROM organisation_settings WHERE organisation_id = 2 AND setting_key LIKE \'feature_%\'");')
    check(other.req('/admin/check-in-sessions.php')[0] == 404, 'an organisation that never asked has them off')
    r = subprocess.run(['php', 'scripts/features.php', '99', 'check_ins', 'on'], cwd=ROOT, env=ENV, capture_output=True, text=True); check(r.returncode == 1 and 'Usage' in r.stderr, 'the switch refuses an organisation that does not exist')
finally:
    srv.terminate(); srv.wait()
    for p in made:
        if p.startswith('uploads/') and os.path.isfile(os.path.join(ROOT, p)): os.remove(os.path.join(ROOT, p))
print(f'\n{passed} passed, {failed} failed'); sys.exit(1 if failed else 0)
