#!/usr/bin/env python3
"""A real installation, made from nothing with the set-up scripts in a temporary copy, then walked through as a stranger, an administrator
and a member of staff. Uses the local MySQL server (credentials from .env) and the database digitalid_setup_test, which it makes and removes:
   python3 tests/real_site.py"""
import glob, html, json, os, re, shutil, stat, subprocess, sys, tempfile, time, urllib.parse, urllib.request, urllib.error

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PORT = 8997; BASE = f'http://localhost:{PORT}'; DB = 'digitalid_setup_test'
local = {k.strip(): v.strip().strip('"\'') for k, v in (l.split('=', 1) for l in open(ROOT + '/.env') if '=' in l and not l.lstrip().startswith('#'))}
local.update({k[5:]: v for k, v in os.environ.items() if k.startswith('TEST_DB_')})   # TEST_DB_HOST and so on: another database server, such as the local MariaDB
# nothing from the shell or this checkout's settings may leak into the new installation
ENV = {k: v for k, v in os.environ.items() if not re.match(r'(DB_|APP_|DEMO_|SMTP_|MAIL_|USE_STAFF|STAFF_|CONTACT_)', k)}
ENV['MAIL_TRANSPORT'] = 'log'
BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15'
passed = failed = 0
def check(c, what):
    global passed, failed
    if c: passed += 1; print('ok   ' + what)
    else: failed += 1; print('FAIL ' + what)

# every page in public/ must be one or the other
REAL = {'403.php', '404.php', '500.php', 'care-core-login.php', 'check-in.php', 'check-in-qr.php', 'entra-login.php', 'id-card.php', 'index.php', 'install.php', 'login.php',
        'login-2fa.php', 'login-link.php', 'logout.php', 'photo-guidelines.php', 'privacy-policy.php', 'security.php', 'pwa-install-prompt.php', 'router.php', 'terms-of-service.php',
        'two-step.php', 'upload-photo.php', 'verify.php', 'verify-email.php', 'view-image.php'}
demo_only = set(re.findall(r"'([a-z0-9-]+\.php)'", open(ROOT + '/includes/real_site.php').read().split('const DEMO_ONLY_PAGES')[1].split('];')[0]))
pages = {os.path.basename(p) for p in glob.glob(ROOT + '/public/*.php')}
check(not (pages - REAL - demo_only), f'every page is listed as real or demonstration only (unlisted: {sorted(pages - REAL - demo_only)})')
check(not (REAL & demo_only) and not (demo_only - pages), 'and in only one list, with no names that no longer exist')

work = tempfile.mkdtemp(prefix='digitalid-setup-')
for d in ('config', 'includes', 'public', 'src', 'shared-auth', 'scripts', 'sql'): shutil.copytree(os.path.join(ROOT, d), os.path.join(work, d))
os.makedirs(work + '/uploads')
def run(*args, ok=True):
    r = subprocess.run(['php', *args], cwd=work, env=ENV, capture_output=True, text=True)
    if ok and r.returncode: print(r.stdout, r.stderr)
    return r
def sql(code, db=DB):
    c = f'$p = new PDO("mysql:host={local.get("DB_HOST", "127.0.0.1").split(":")[0].replace("localhost", "127.0.0.1")};port={(local.get("DB_HOST", "").split(":") + [local.get("DB_PORT", "3306")])[1]}", getenv("U"), getenv("P"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); ' + (f'$p->exec("USE {db}"); ' if db else '') + code
    r = subprocess.run(['php', '-r', c], env={**ENV, 'U': local.get('DB_USER', 'root'), 'P': local.get('DB_PASS', '')}, capture_output=True, text=True)
    if r.returncode: sys.exit('sql failed: ' + r.stdout + r.stderr)
    return r.stdout.strip()
value = lambda q: sql(f'echo $p->query("{q}")->fetchColumn();')
srv = None
try:
    sql(f'$p->exec("DROP DATABASE IF EXISTS {DB}"); $p->exec("CREATE DATABASE {DB} CHARACTER SET utf8mb4");', db=None)
    print('-- settings')
    open(work + '/other.env', 'w').write('FROM_EMAIL=hello@example.test\nSMTP_SECURE=ssl\nOTHER_SECRET=must-not-be-copied\nDB_PASS=not-this\n')
    args = ['scripts/init-env.php', '--url=https://id.example.test', f'--db={DB}', f'--user={local.get("DB_USER", "root")}', f'--pass={local.get("DB_PASS", "")}', f'--db-host={local.get("DB_HOST", "127.0.0.1")}', '--mail-from=' + work + '/other.env']
    check(run('scripts/init-env.php', '--url=http://id.example.test', '--db=x', '--user=x', '--pass=x', ok=False).returncode == 1 and run('scripts/init-env.php', '--url=https://id.example.test', '--db=my_demo', '--user=x', '--pass=x', ok=False).returncode == 1, 'an insecure address or a demonstration database is refused')
    r = run(*args); env_text = open(work + '/.env').read() if os.path.exists(work + '/.env') else ''
    check(r.returncode == 0 and 'DEMO_MODE=false' in env_text and 'APP_ENV=production' in env_text and re.search(r'APP_KEY=\S{40,}', env_text) is not None, 'the settings file is written for a real installation')
    check('MAIL_FROM=hello@example.test' in env_text and 'CONTACT_EMAIL=hello@example.test' in env_text and 'must-not-be-copied' not in env_text and 'not-this' not in env_text, 'only the mail settings are copied from the other file')
    check(stat.S_IMODE(os.stat(work + '/.env').st_mode) == 0o600 and local.get('DB_PASS', 'x' * 9) not in r.stdout.split('database')[0], 'readable by its owner only')
    check(run(*args, ok=False).returncode == 1 and open(work + '/.env').read() == env_text, 'a second run changes nothing')

    print('-- database and first organisation')
    check(run('scripts/create-organisation.php', 'Too Soon', 'a@example.test', 'A', 'B', ok=False).returncode != 0, 'an organisation cannot be made before the database')
    first = run('scripts/setup-db.php'); n = value(f"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{DB}'")
    again = run('scripts/setup-db.php')
    check(first.returncode == 0 and again.returncode == 0 and int(n) >= 20 and value(f"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{DB}'") == n and value('SELECT COUNT(*) FROM roles') == '4', f'the database is made, and making it again is harmless ({n} tables)')
    made = run('scripts/create-organisation.php', 'Heather Care', 'Boss@heather.example.test', 'Morag', 'Boss')
    check(made.returncode == 0 and 'sign-in link was emailed' in made.stdout and 'login-link.php?t=' not in made.stdout, 'the organisation is made and its administrator emailed, with the link not shown')
    check(value('SELECT COUNT(*) FROM organisations') == '1' and value("SELECT domain FROM organisations") == 'heather.example.test' and value("SELECT r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id") == 'organisation_admin', 'with one administrator')
    mail = [json.loads(l) for l in open(work + '/storage/mail.log')]
    link = re.search(r'https://id\.example\.test(/\S*login-link\.php\?t=[a-f0-9]{64})', mail[-1]['text'])
    check(bool(link) and mail[-1]['to'] == 'boss@heather.example.test' and '7 days' in mail[-1]['text'], 'the email holds a link that lasts seven days')
    check(int(value('SELECT TIMESTAMPDIFF(HOUR, NOW(), expires_at) FROM login_links')) >= 160, 'and it really does')
    check(run('scripts/create-organisation.php', 'Again', 'boss@heather.example.test', 'A', 'B', ok=False).returncode == 1 and run('scripts/create-organisation.php', 'Again', 'other@heather.example.test', 'A', 'B', ok=False).returncode == 1 and value('SELECT COUNT(*) FROM organisations') == '1', 'the same person or domain cannot be added twice')

    print('-- the front door')
    srv = subprocess.Popen(['php', '-d', 'display_errors=0', '-S', f'localhost:{PORT}', '-t', 'public', 'public/router.php'], cwd=work, env={**ENV, 'APP_URL': BASE}, stdout=subprocess.DEVNULL, stderr=open(work + '/server.log', 'w'))
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k): return None
    class Client:
        def __init__(self): self.sid = None; self.op = urllib.request.build_opener(NoRedirect)
        def req(self, path, data=None):
            body = urllib.parse.urlencode(data).encode() if data is not None else None
            hd = {'User-Agent': BROWSER, **({'Content-Type': 'application/x-www-form-urlencoded'} if body else {}), **({'Cookie': 'PHPSESSID=' + self.sid} if self.sid else {})}
            try: x = self.op.open(urllib.request.Request(BASE + path, data=body, headers=hd)); code, out, hs = x.status, x.read(), x.headers
            except urllib.error.HTTPError as e: code, out, hs = e.code, e.read(), e.headers
            for c in hs.get_all('Set-Cookie') or []:
                m = re.match(r'PHPSESSID=([^;]+)', c)
                if m and m.group(1) != 'deleted': self.sid = m.group(1)
            return code, out.decode('utf-8', 'replace'), hs
        def enter(self, path):
            _, b, _ = self.req(path); m = re.search(r'name="csrf_token" value="([^"]+)"', b); t = re.search(r'name="t" value="([a-f0-9]+)"', b)
            if not (m and t): return 0, ''
            s, _, h = self.req('/login-link.php', {'csrf_token': m.group(1), 't': t.group(1)}); return s, h.get('Location', '')
    for _ in range(40):
        try: urllib.request.urlopen(BASE + '/login.php', timeout=2); break
        except Exception: time.sleep(0.25)
    stranger = Client()
    s, _, h = stranger.req('/'); check(s == 302 and h.get('Location', '').endswith('/login.php'), 'a stranger at the address is asked to sign in')
    gone = {p: stranger.req('/' + p)[0] for p in sorted(demo_only)}
    check(all(s == 404 for s in gone.values()), f'none of the sales pages or account forms is there ({[p for p, s in gone.items() if s != 404]})')
    s, login, _ = stranger.req('/login.php')
    check(s == 200 and 'register.php' not in login and 'request-access.php' not in login and 'Your organisation adds you' in login, 'the sign-in page offers no registration')

    BAD_WORDS = re.compile(r'(?i)\b(demonstration|explore the demo|invented people|resets every night)\b')
    def walk(client, start, who):
        seen, queue, broken, outside, wording = set(), list(start), [], [], []
        while queue and len(seen) < 150:
            path = queue.pop(0)
            if path in seen: continue
            seen.add(path)
            s, body, h = client.req(path)
            if s in (301, 302, 303):
                to = urllib.parse.urlsplit(h.get('Location', '')); queue.append(to.path + ('?' + to.query if to.query else '')) if not to.netloc or to.netloc == f'localhost:{PORT}' else None
                continue
            name = os.path.basename(urllib.parse.urlsplit(path).path)
            if s != 200 or re.search(r'(Fatal error|<b>Warning</b>|<b>Notice</b>|<b>Deprecated</b>)', body): broken.append((path, s)); continue
            if name in demo_only: broken.append((path, 'demonstration page served'))
            shown = re.sub(r'<(script|style)\b.*?</\1>', ' ', body, flags=re.S | re.I)
            if BAD_WORDS.search(shown): wording.append((path, BAD_WORDS.search(shown).group(0)))
            for ref in re.findall(r'(?:href|action|src)="([^"#]*)', shown):
                ref = html.unescape(ref)
                if re.search(r'findcarescotland\.com/software', ref): outside.append((path, ref))
                u = urllib.parse.urlsplit(urllib.parse.urljoin(BASE + path, ref))
                if u.netloc != f'localhost:{PORT}' or not (u.path.endswith('.php') or u.path == '/') or u.path.endswith(('logout.php', 'view-image.php', 'proxy-image.php')) or '/api/' in u.path: continue
                queue.append(u.path + ('?' + u.query if u.query else ''))
        check(not broken, f'{who}: every link leads somewhere ({len(seen)} addresses) {broken[:6]}')
        check(not outside, f'{who}: nothing sends them to the sales site {outside[:4]}')
        check(not wording, f'{who}: it never calls itself a demonstration {wording[:4]}')
        return seen

    walk(stranger, ['/login.php', '/verify.php', '/privacy-policy.php', '/terms-of-service.php', '/install.php', '/login-link.php', '/photo-guidelines.php', '/nothing-here.php'][:-1], 'a stranger')
    admin = Client()
    s, to = admin.enter(link.group(1)); check(s == 302 and 'id-card.php' in to, 'the administrator signs in from the email')
    s, to = Client().enter(link.group(1)); check(s == 0, 'the link cannot be used again')
    s, _, h = admin.req('/'); check(s == 302 and h.get('Location', '').endswith('/admin/employees.php'), 'an administrator starts at their staff')
    seen = walk(admin, ['/', '/id-card.php', '/admin/employees.php'], 'an administrator')
    check({'/admin/employees.php', '/admin/care-core-settings.php', '/admin/two-step.php', '/admin/verification-logs.php'} <= {p.split('?')[0] for p in seen}, 'the walk reached the administration pages')
    check(not any('check-in' in p or 'entra-settings' in p or 'microsoft' in p for p in seen), 'check-ins and Microsoft are not offered')

    print('-- two-step sign-in without a password')
    def two(client, data=None):
        s, b, _ = client.req('/two-step.php')
        if data is None: return s, b
        m = re.search(r'name="csrf_token" value="([^"]+)"', b); return client.req('/two-step.php', {'csrf_token': m.group(1), **data})[:2]
    s, page = two(admin, {'action': 'start'}); secret = re.search(r'<strong>((?:[A-Z2-7]{4} ?)+[A-Z2-7]*)</strong>', page)
    def code(offset=0):
        import base64, hashlib, hmac, struct
        key = base64.b32decode(secret.group(1).replace(' ', '')); h = hmac.new(key, struct.pack('>Q', int(time.time()) // 30 + offset), hashlib.sha1).digest(); o = h[-1] & 15
        return '%06d' % ((struct.unpack('>I', h[o:o + 4])[0] & 0x7fffffff) % 1000000)
    s, page = two(admin, {'action': 'enable', 'code': code(-1)}); codes = re.findall(r'<li>([0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4})</li>', page)
    check(bool(secret) and len(codes) == 8, 'it can be switched on, and gives recovery codes')
    s, page = two(admin, {'action': 'disable', 'password': 'not-it'}); check('not right' in page and value('SELECT COUNT(*) FROM user_security WHERE totp_enabled_at IS NOT NULL') == '1', 'it cannot be switched off without proof')
    s, page = two(admin, {'action': 'codes', 'password': code(0)}); fresh = re.findall(r'<li>([0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4})</li>', page)
    check(len(fresh) == 8 and fresh != codes, 'a code from the app is proof enough for new recovery codes')
    s, page = two(admin, {'action': 'disable', 'password': fresh[0]}); check('switched off' in page and value('SELECT COUNT(*) FROM user_security') == '0', 'and a recovery code to switch it off')

    # a member of staff, as Care Core would add them
    staff_link = subprocess.run(['php', '-r', '''require "config/config.php"; $db = getDbConnection(); $db->prepare("INSERT INTO users (organisation_id, email, password_hash, first_name, last_name, is_active, email_verified) VALUES (1,'sam@heather.example.test','x','Sam','Carer',1,1)")->execute(); $u = (int) $db->lastInsertId(); $db->exec("INSERT INTO user_roles (user_id, role_id) VALUES ($u, 3)"); $r = Employee::create($u, 1, "HC001", "HC001"); if (!$r["success"]) { fwrite(STDERR, $r["message"]); exit(1); } echo MagicLink::invite($u)[0];'''], cwd=work, env=ENV, capture_output=True, text=True)
    staff = Client(); s, to = staff.enter(staff_link.stdout.strip().replace('https://id.example.test', ''))
    check(staff_link.returncode == 0 and s == 302, 'a member of staff signs in with a link ' + staff_link.stderr[-200:])
    s, _, h = staff.req('/'); check(h.get('Location', '').endswith('/id-card.php'), 'staff start at their card')
    s, card, _ = staff.req('/id-card.php'); check(s == 200 and 'HC001' in card and 'data:image/svg+xml' in card, 'the card shows their reference and a code')
    walk(staff, ['/', '/id-card.php'], 'a member of staff')
    errors = [l for l in open(work + '/server.log') if re.search(r'PHP (Fatal|Warning|Notice|Parse)', l)]
    check(not errors, f'the server logged no PHP errors {errors[:3]}')
finally:
    if srv: srv.terminate(); srv.wait()
    sql(f'$p->exec("DROP DATABASE IF EXISTS {DB}");', db=None)
    shutil.rmtree(work)
print(f'\n{passed} passed, {failed} failed'); sys.exit(1 if failed else 0)
