# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Critical Standards

**UK English Only** - ALL code, comments, documentation, and user-facing text must use UK English:
- `organisation` not `organization`
- `synchronisation` not `synchronization`
- `colour`/`centre` in text (CSS properties like `color`/`center` are fine)
- See `DEVELOPMENT_GUIDELINES.md` for complete spelling list

**No Emojis** - Use Font Awesome 6 icons instead (loaded in `includes/header.php`):
```html
<i class="fas fa-lock"></i>      <!-- not 🔒 -->
<i class="fas fa-building"></i>  <!-- not 🏢 -->
```

## Project Overview

Multi-tenant digital ID card system for social care providers. Provides secure, verifiable employee identification with QR codes, NFC, and visual verification.

**Stack:** PHP 8.0+ / MySQL / Server-rendered PHP with PWA support / TypeScript MCP server

## Development Commands

```bash
# Start local server (runs on localhost:8000)
./start.sh
# or: php -S localhost:8000 -t public public/router.php

# Run PHP unit tests
./vendor/bin/phpunit                    # All tests
./vendor/bin/phpunit tests/Unit         # Unit tests only
./vendor/bin/phpunit --filter TestName  # Single test

# Run E2E tests (Playwright)
npm test                    # All browsers
npm run test:headed         # With browser UI
npm run test:ui             # Interactive UI mode
npm run test:debug          # Debug mode

# MCP Server
cd mcp-server && npm install && npm run build
npm start       # Run server
npm run dev     # Watch mode
```

### Database Setup

`sql/tables.sql` is the one definition of the tables (the older files in `sql/` and `shared-auth/migrations/` are history: do not run them).

```bash
php scripts/setup-db.php   # the database named in .env: creates what is missing, drops nothing; run again after a restore
```

## Architecture

### Multi-Tenant Isolation

ALL database queries MUST filter by `organisation_id`. The user's organisation is stored in session on login.

```php
// Correct - always filter by organisation
$stmt = $pdo->prepare("SELECT * FROM employees WHERE organisation_id = ? AND id = ?");
$stmt->execute([$organisationId, $employeeId]);

// Wrong - data leak across tenants
$stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
```

### Authentication Flow

```
Request → config/config.php (bootstrap, session)
        → shared-auth/src/Auth.php (validate session)
        → shared-auth/src/RBAC.php (check permissions)
        → Page logic (filtered by organisation_id)
```

### Key Components

| Location | Purpose |
|----------|---------|
| `config/config.php` | Application bootstrap, constants, autoloader |
| `shared-auth/src/` | Auth.php, RBAC.php, CSRF.php, OrganisationalUnits.php |
| `src/classes/DigitalID.php` | ID card creation, time-limited tokens (5 min default) |
| `src/classes/VerificationService.php` | Token verification, audit logging |
| `src/classes/EntraIntegration.php` | Microsoft Entra/365 SSO |
| `src/classes/StaffServiceClient.php` | External staff API integration |
| `public/verify.php` | Public verification page |

### Database Tables

- `organisations` - Multi-tenant organisations
- `employees` - Employee records (links to `users` and `organisations`)
- `digital_id_cards` - Active ID cards with QR/NFC tokens
- `verification_logs` - Complete audit trail
- `organisational_units` - Hierarchical structure (region → area → service)

### External Integrations

**Microsoft Entra** - OAuth SSO, employee sync from Azure AD. Tracked in `entra_sync` table.

**Staff Service API** - Webhook at `public/api/staff-service-webhook.php`, cron sync via `scripts/sync-staff-service.php`.

## Code Patterns

### RBAC Permission Checks

```php
use SharedAuth\RBAC;

if (!RBAC::hasPermission('manage_employees')) {
    header('Location: /access-denied.php');
    exit;
}
```

### CSRF Protection

```php
use SharedAuth\CSRF;

// In forms
<input type="hidden" name="csrf_token" value="<?php echo CSRF::generateToken(); ?>">

// In handlers
if (!CSRF::validateToken($_POST['csrf_token'] ?? '')) {
    die('Invalid CSRF token');
}
```

### Adding a New Page

```php
<?php
require_once __DIR__ . '/../config/config.php';
use SharedAuth\Auth;
Auth::requireAuth();
?>
<?php include __DIR__ . '/../includes/header.php'; ?>
<!-- Page content -->
<?php include __DIR__ . '/../includes/footer.php'; ?>
```

## Environment Configuration

Copy `.env.example` to `.env` and configure:
- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` - Database credentials
- `APP_URL` - Application URL
- `ENTRA_CLIENT_SECRET` - Optional Microsoft Entra integration
- `STAFF_SERVICE_URL`, `STAFF_SERVICE_API_KEY` - Optional Staff Service API

The MCP server requires `ORGANISATION_ID` in its `.env` for organisation-scoped access.

## Migration Notes

Schema changes documented in:
- `RUN_EMPLOYEE_MIGRATION.md`
- `RUN_REFERENCE_MIGRATION.md`
- `sql/migrate_organisational_units.sql`

## Design Context

### Users
Two primary audiences for the public-facing site (marketing pages, docs, verification page):

- **Care sector buyers/admins** — managers, IT leads, and compliance officers at social care organisations, evaluating or configuring the product on desktop during work hours. Need to see credibility, compliance credentials, and clear product capability.
- **Service users & families** — vulnerable people, elderly clients, and their families verifying a carer's identity via the public verification page. Likely lower digital confidence, may be anxious or unfamiliar with QR/digital verification, and may rely on larger text/higher contrast.

(Care staff using their own ID card day-to-day, and third parties like bank/building security scanning QR codes, are secondary audiences for the logged-in/verification product surfaces — worth keeping in mind for those specific flows even though the critique above focused on buyers and service users.)

### Brand Personality
**Calm & reassuring.** This is a compliance/safeguarding product in a regulated sector — the interface should feel understated and trustworthy, minimising anxiety rather than projecting startup energy or corporate flash. Confidence should come from clarity and competence, not from bold sales-y styling.

### Aesthetic Direction
- Keep the existing blue (`#2563eb`) + cyan (`#06b6d4`) brand hues — there's recognition value already built up — but refine into a deliberate, tokenised palette rather than scattered hard-coded hex values.
- Move off system-default fonts (current stack is `-apple-system, Segoe UI, Roboto...`) toward a considered typographic pairing that still reads as professional/institutional, not playful.
- Favour calm, low-contrast-noise layouts: generous whitespace, clear hierarchy, minimal decorative flourish. Avoid anything that reads as "generic AI SaaS" (gradient text, glassmorphism, glowing dark-mode accents, identical card grids).
- No emojis anywhere — Font Awesome 6 icons only (existing project rule).
- UK English throughout (existing project rule).

### Design Principles
1. **Reassurance over flash** — every screen a service user or family member lands on (especially verification) should reduce anxiety: clear pass/fail states, plain language, no jargon.
2. **Tokenise before styling** — introduce CSS custom properties for colour/spacing/type so "refine the palette" work is centralised, not another round of hard-coded hex values.
3. **Accessible by default (WCAG 2.1 AA)** — colour contrast, keyboard access, readable type sizes, and reduced-motion support are baseline requirements, not nice-to-haves, given elderly/vulnerable end-users.
4. **Institutional trust, not corporate sales energy** — lean toward calm/official over bold marketing-site tropes (large gradient hero metrics, aggressive CTAs).
5. **Two audiences, two moods within one system** — buyer/admin-facing marketing and docs pages can be a little more confident/capable in tone; the public verification page should be the calmest, simplest, most reassuring surface in the product.

## Backups, the Staff Service link and the notes folder (23 Nov 2026)
`scripts/backup.php` (database plus `uploads/`) writes to `../backups-digitalid/`, beside the web folder, with checksums and a manifest; `scripts/restore-check.php FILE --into=SCRATCH_DB` proves a restore (scratch name must contain "restore" or "test"). The admin menu shows the older **Staff Service** link only to an organisation that has `use_staff_service` on (Care Core replaced it). Old one-off notes (migration runbooks, Hostinger fixes, readiness reviews, the Staff Service integration) are in `docs/archive/`; `INTEGRATION.md` now describes the Care Core link.

## Two-step sign-in (23 Nov 2026)
`src/classes/TwoFactor.php` + `Totp.php` (authenticator app codes, 8 one-time recovery codes; secret sealed with `CareCore::seal`; tables `user_security`, `recovery_codes` created by `ensureSchema()`). `Auth::login()` returns `['error' => 'second_step_required']` and `Auth::loginUserById($id, $secondStep = true)` returns `'second_step_required'` when it is on, after setting `$_SESSION['pending_2fa']`; `public/login-2fa.php` finishes the sign-in with `loginUserById($id, false)`. Covered: password login (also the legacy Staff Service password path), emailed link. Not covered by design: Microsoft sign-in (Entra decides) and the shared demo accounts (`demo-enter.php` passes `false`; they cannot enable it). People manage it at `public/two-step.php`; an administrator resets it at `admin/two-step.php`; `scripts/reset-two-factor.php email` for a locked-out administrator. Tests: `tests/Unit/TwoFactorTest.php`.
**Requiring it:** `TwoFactor::requirement($org)` (`off`, `admins`, `everyone`, stored in `organisation_settings` key `require_two_step`), set on `admin/two-step.php`. `Auth::requireLogin()` redirects anyone for whom `TwoFactor::mustSetUp()` is true to `two-step.php?required=1` (except `two-step.php`, `logout.php`, `login-2fa.php`; the admin page of the same name is not exempt). People with no password (Microsoft sign-in) and the demo accounts are exempt.

## Care Core reads are retried

`CareCoreClient` asks again (after 2, 5 and 10 seconds, at most 60 seconds of waiting per pass) when a GET gets a server error: on the shared host Care Core sometimes cannot answer for a moment when asked many things quickly. Creating or deleting is never repeated.

## Dates and times

Saved times are UTC (every connection's session is `+00:00`); everything people see, and every "today", is UK. Show a saved time with `uk_time()`, compare it in PHP with `db_ts()`, in SQL with `NOW()` or `uk_day_start($date)`; save a time someone typed with `saved_from_uk()`; write other times with `NOW()` or `gmdate()`; put today into a query with `sql_today()` (`shared-auth/src/time.php`). Never `CURDATE()`, `date(strtotime($row['…_at']))` or `DATE(…_at)`. The server has no named time zones, which is why the session is not set to UK time. `php tests/uk_time_test.php` checks this and reads the code.

## Database connections (1 Dec 2026)

`connectWithRetry()` in `shared-auth/src/Database.php` tries a refused connection (error 2002, which the shared host now and then gives) three more times; any other error fails at once. Test: `php tests/lookup_and_connection_test.php` (also covers looking up a Staff Service linked person, which crashed QR checks until then).

## Photographs, signatures and logos (1 Dec 2026)

Until 1 Dec 2026 `view-image.php` served any approved photograph, signature or logo to anyone who had its file name, without signing in. Now `src/classes/ImageAccess.php` is the only place that decides, and every route to an image must ask it:

- signed in to the same organisation: its logo; a person's photograph or signature only if it is their own or they administer the organisation (the platform administrator may see any). A file no record points at is shown to nobody.
- not signed in: only a ten-minute signed link (`ImageAccess::link()`), made by `verify.php` after a check has just succeeded, for the approved photograph and logo. Never for a photograph awaiting approval. Do not call it anywhere else.
- every refusal is the same 404.

Never point an `<img>` at an uploads path or add another way to read `uploads/`. Test: `python3 tests/image_access.py` (local demo database `digitalid_review_demo`; it rebuilds it). PHPUnit needs the local server on the same database as `phpunit.xml`: `DB_NAME=digital_ids_test php -S localhost:8000 -t public public/router.php`.

## Who may do what (1 Dec 2026)

A review before the first real installation found that several routes did not stay inside one organisation. The rules, tested by `python3 tests/boundaries.py` (rebuilds the local demo database):

- Every id that arrives in a request (session, check-in, employee, user, unit, parent unit, manager) is checked against the signed-in person's organisation before it is used. Put the check where every caller passes (the model), as in `Employee::create()` and `OrganisationalUnits`.
- Check-ins: a member of staff acts only for themselves; an organisation administrator for their own staff; attendance lists are for administrators. Anything that changes a record needs the security token, however the request is encoded (a JSON body is no exception).
- An uploaded picture is named for what it is (`ImageAccess::extensionFor()`), never from the file name it arrived with. No SVG.
- Where staff come from Care Core, nobody can register themselves, and the older Staff Service password is not tried.
- A new session number at every sign-in. Microsoft sign-in checks the one-time `state` value.

When you add a page or an API, add its "another organisation tries it" case to the test.

## Parts that are off unless asked for (1 Dec 2026)

Check-in sessions and the Microsoft connection (sign-in, Entra import, Microsoft 365 sync) are **off** for every organisation until switched on for it with `php scripts/features.php <organisation-id> check_ins|microsoft on|off` (the user's decision: a pilot gets neither unless the provider asks). `src/classes/Features.php` is the only judge. Every page or API of such a part calls `Features::required()` after its sign-in and role checks, links to it are hidden with `Features::on()`, and nothing is sent to Microsoft while it is off (`EntraIntegration::isEnabled()` and every `Microsoft365Integration` method ask first). The public demonstration shows check-ins. Records are kept when a part is switched off. Tested at the end of `tests/boundaries.py`.

## A real installation (1 Dec 2026)

Set up by script, never by hand (tested end to end by `python3 tests/real_site.py`, and `sh ../suite-checks/bin/test-on-mariadb.sh digital-id`):

```bash
php scripts/init-env.php --url=https://... --db=NAME --user=USER --pass=PASSWORD --mail-from=/path/to/another/.env [--contact=address]
php scripts/setup-db.php
php scripts/create-organisation.php "Organisation name" admin@example.org "First" "Last"    # emails a 7-day sign-in link
# in Care Core:
php scripts/connect-product.php <slug> "Digital ID" https://... --out=/path/handover.json --scopes=people.read,staff.read,compliance.read,webhooks.manage --no-webhook --callback=/care-core-login.php
# then here:
php scripts/connect-care-core.php /path/handover.json     # reads the staff, switches on Care Core sign-in, deletes the file
```

Nightly: `scripts/sync-care-core.php`.

**It knows it is real:** with `DEMO_MODE=false` the sales pages and account-request forms listed in `includes/real_site.php` are not found, `/` sends a stranger to sign in and everyone else to their work, there is no registration, and the footer holds only privacy, terms and installing. Every new page in `public/` must be added to that list or to the real list in `tests/real_site.py`.

Accounts made by the scripts or by Care Core have no known password: they sign in by emailed link or through Care Core, so two-step sign-in is switched off or renewed with a code from the app (or a recovery code), not only a password.

## Pilot readiness work, continued (1 Dec 2026)

**Export (check 10):** `php scripts/export-organisation.php <organisation-id> [--password-stdin] [--to=DIR]` writes one zip (a CSV and an exact JSON per kind of record, that organisation's photographs and logo, a README and a manifest with checksums; default folder `../exports-digitalid/`). `php scripts/export-organisation.php --check` writes nothing. The engine is `src/classes/OrgExport.php` (the same logic as Care Core, Incident Core, Policy Core and Learning Core, but no namespace and an explicit `files` list instead of a folder); the map of what is left out and why is `src/classes/ExportMap.php`. It REFUSES TO RUN when a table cannot be tied to an organisation, or a column looks like a secret, and the map does not say what to do: so when you add a table or column, update the map (`tests/org_export.php` fails first). Left out: password hashes, verification tokens, card QR/tap secrets, settings rows that hold keys or secrets, two-step secrets and recovery codes, sign-in links. Files are followed only if they sit inside `uploads/`. There is no audit trail to record the export in (Digital ID has none).

**Photographs are drawn again on upload (`ImageAccess::save()` / `redraw()`):** JPEG and PNG only, orientation note applied, hidden details (where and when it was taken, the phone) dropped, longest side 1600px. Used by `upload-photo.php`, `admin/employees-edit.php` and `admin/reference-settings.php`. `tests/image_clean_test.php` proves it. The privacy and security pages say this: keep them true.

**Privacy, terms and security pages are now plain statements of what the code does** (modelled on Learning Core's): `public/privacy-policy.php`, `public/terms-of-service.php`, `includes/security_real.php` (shown by `public/security.php` when `DEMO_MODE` is false; the demo keeps its long sales page). Rules: say only what is true; the privacy page lists what is held (including the checker's network address and browser in `verification_logs`), the single `PHPSESSID` cookie and the temporary rate-limit files; no retention period is claimed (none is set); the "no independent security review yet" sentence stays until one is done; the backup sentence ("every night, a locked copy away from the server") is only true once the real installation's crons and `seal-backups` include it, so check that before a real organisation is let in. Change the pages when what is held changes.

**Accessibility audit (check 9):** `python3 tests/tools/a11y_audit.py [--quick]` (needs Chrome, `../suite-design/tools/axe.min.js`, a local database; uses `digitalid_audit_demo`). Every page as every role (guest, staff, admin, superadmin), the demonstration and then as a real installation, at 1280px and 320px with text spacing; the helper router is `tests/tools/dev-session-router.php` (development only: refuses unless `DID_DEV_ROUTER=1` and the database name contains "audit"). Rules it enforces: headings never skip a level, icon-only links have a label, buttons and fields at least 44px, other targets at least 24px, checkboxes not stretched, scrolling `<pre>` focusable, contrast.

**The real installation (made 1 Dec 2026): `https://app-id.findcarescotland.com`** (Hostinger folder `~/domains/app-id.findcarescotland.com/public_html`, cloned from this repo's `main` by `git fetch` + `reset --hard`, so a release is `sh ~/suite-checks/bin/deploy-pull.sh app-id`; database `u248320297_appid`, its password generated on the server and only in `.env`; `DEMO_MODE=false`). One organisation, "Find Care Scotland pilot" (administrator William Ellis, hello@findcarescotland.com, signs in by emailed link or through Care Core), joined to the real Care Core (9 staff read on 1 Dec). Crons: backup 02:43 (written to `~/domains/app-id.findcarescotland.com/backups-digitalid/`, beside the web folder), Care Core sync 02:48; `suite-checks/bin/seal-backups.php` (02:50) seals the backups and `.env` off the server (`digital-id-app`). Open: the user's phone trial and a Care Core sign-in and leaver trial on this site, a restore trial of a sealed backup, and the first scheduled backup (night of 1 Dec). Mail: the sender falls back to the SMTP mailbox when `MAIL_FROM` is unset (the copied settings had none, and the mail server refused `noreply@example.com`).

**1 Dec 2026, evening:** the full accessibility audit passed with no problems (234 page checks, every page, role and width, demonstration and real). The invitation email reached hello@findcarescotland.com. An export of the real organisation was made on the server (15 kinds of record, 9 staff), opened with its password, unreadable without it, then deleted. Still open: phone trial, Care Core sign-in and leaver trial on the real site, a restore trial of a sealed backup, the first scheduled backup (night of 1 Dec).

**Care Core events (1 Dec 2026, found in the real leaver trial):** Care Core only sends the event types a subscription asked for. Digital ID handled `user.disabled` but never subscribed to it, so a login disabled in Care Core stayed live here while four other products cut it off within a minute. `CareCore::EVENTS` now includes `user.disabled`; after any change to that list run `php scripts/resubscribe-care-core.php` on every installation (new subscription first, then the old one removed). Leaving date semantics (all products): the date is the LAST day, so access runs to the end of it (`employees.leaves_on`); the immediate cut-off is "Disable" on Care Core's Admin → Users, which sends `user.disabled`.
