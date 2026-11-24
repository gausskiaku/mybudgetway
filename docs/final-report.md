# MyBudgetWay — build report

All work is in `C:\wamp64\www\budget`, committed to a **local** git repository (no remote, nothing
pushed). All data used in seeders and tests is invented.

## Results (after round 2)

- `php vendor/bin/pest` (MySQL `mybudgetway_test`): **281 passed, 0 failed, 2355 assertions**.
- `php vendor/bin/pint`: clean.
- `npm run build`: OK (CSS 65 kB, JS 378 kB / 132 kB gzip, Inter woff2 files).
- `php artisan route:list --except-vendor`: 129 application routes (163 with Fortify/Livewire).
- Checked in a browser at 390 × 844: app pages and every admin page, no horizontal widening,
  bottom bars stay fixed while scrolling.

## Round 2 (owner requests after the first build)

| Request | What was done | Commit |
|---|---|---|
| Fixed mobile bottom bar | Cause found: hidden labels inside horizontal scrollers widened the page (annual grid ~1000 px), so the "fixed" bar moved with it. Fixed at the source, sticky header, bottom padding with safe area. | df7a934 |
| Obvious "Menu" | Header button (top left) opens a full menu sheet: every section, space switcher, profile, language, theme, logout — every section in ≤ 2 taps. `/more` page fallback. | df7a934 |
| Bottom bar order | Overview, Planning, + (centred), Transactions, Goals. If Goals is off: What-if; if that is off too: Reports. | d75cd35 |
| Landing page | Public `/` for guests (FR/EN): hero, product preview in HTML/SVG with invented numbers, how it works, features, couples & families, privacy, FAQ accordion, final call to action, privacy & terms pages, Open Graph image, no external resources. | 8ef42d9 |
| Excel/CSV import | Upload → preview → category matching (existing / new / skip) → confirm in one DB transaction → undo (`import_batches`). CSV template, validation, file contents never logged. | df7a934 |
| Allowance link | A household "allowance" line linked to the member's personal space (planned and actual), synced both ways, isolation-tested. | e221f70 |
| Admin settings | Full settings area — see below. | d75cd35, 387d057 |

### Admin settings area

Stored in `platform_settings` (typed, cached, secrets encrypted with the app key and never sent
back to the browser: the form shows "a value is saved" with a replace field and a "remove" box).
Every change writes an `admin.setting.updated` audit row with the **key name only**.

1. **Branding**: app name everywhere (titles, headers, every translated string through a
   branded translator, emails, export files, manifest, landing), taglines FR/EN, logo upload (SVG
   sanitised — scripts, event handlers, external links, entities removed; PNG re-encoded), app icon
   (square PNG resized to 192/512/maskable/180), accent colour (CSS variable), support email
   (footer, legal pages).
2. **Email (SMTP)**: mailer, host, port, encryption, username, password (encrypted), sender;
   applied at runtime over `.env`; "Send a test email".
3. **Announcements**: bilingual, info/warning/success, banner or popup, audience
   (everyone / new users 14 days / admins), start/end, dismissible, show once, on/off;
   dismissals stored per user.
4. **Maintenance**: on/off, bilingual message, optional end time (switches off by itself),
   admins keep working, secret bypass link shown once, landing page shows the message, others get
   a 503 page.
5. **Registration & access**: open / invitation only / closed, email verification on/off (with a
   warning), minimum password length, session lifetime, 2FA required for admins (an admin cannot
   turn it on without 2FA on their own account), login attempts per minute.
6. **Languages & formats**: default language, available languages, default currency for new
   spaces, date format.
7. **Feature toggles**: what-if, goals/projects, report exports, Excel import, allowance link,
   install prompt — hidden in navigation and blocked by middleware (404).
8. **Legal pages**: privacy & terms in FR/EN Markdown (raw HTML stripped, unsafe links removed);
   empty = built-in text.
9. **Landing content**: hero title/subtitle, button labels, FAQ FR/EN (`Q:` / `A:` blocks),
   section toggles; the register button disappears when registration is not open.
10. **Users**: search, metadata-only detail, suspend/activate, resend verification, force a new
    password (old one disabled, sessions closed, reset link sent), promote/demote (the last admin
    can never be removed), delete with typed email confirmation.
11. **System**: PHP/Laravel versions, database, jobs, scheduler last run (heartbeat every
    minute), disk space, mailer, environment; test email; clear caches; **encrypted database
    backup** (AES-256 zip, archive password chosen at download, never stored; admins with 2FA
    only, current password required); security events; admin audit log.
12. **Dashboard**: aggregate counts only (users, verified, active 30 days, new 7 days, suspended,
    spaces, shared spaces, failed logins), spaces by type, sign-ups per month chart. No amounts.

Every admin screen is mobile-first: sticky header with a Menu sheet listing all admin sections,
fixed bottom bar (Overview, Users, Settings, System), cards instead of tables, bottom-sheet forms,
44 px+ targets.

Tests: `tests/Feature/Admin/PlatformSettingsTest.php` (16) and `AdminAreaTest.php` (14) cover each
setting being saved and applied, admin-only access (404 for others), secrets never rendered,
announcements (dates, audience, once, dismissal), maintenance bypass, registration modes,
verification off, password length, login limit, 2FA requirement, uploads sanitised, mail test,
backup encryption. The architecture test now covers both `Admin` and `Platform` modules.

## What was built in round 1, by phase

| Phase | Content | Commit |
|---|---|---|
| 2 Foundation | Auth, verification, workspaces, roles, invitations, isolation, i18n, design system, navigation, admin stub | e278452 |
| 3 Engine | Pure engine with brick/money: planned/actual/projected chains, category alerts 80/100 + Unplanned, variance breakdown, goal ETA, warnings; spec cases and scenarios E, F, G as tests | 1909674 |
| 4 Planning | Categories, income sources, plan entries with revisions, monthly + annual views, opening balance, adjustments, month closing | c2fbf00 |
| 5 Tracking | Transactions, quick add (`12+8+30`), income received/cancelled, filters, member attribution, merchant memory, undo | 83ac4ec |
| 6 Dashboard | Planned/Actual/Projected timeline, explanations in words, budget status, warnings, period picker, onboarding | ce8099c |
| 7 Goals + recurring | Goals, contributions, ETA, project items, funding sources; recurring rules with idempotent generation | b5e641b |
| 8 What-if | Scenarios as deltas over the plan, live builder, compare, apply with exact diff | cbc662d |
| 9 Reports | Monthly/annual/custom reports, charts, CSV/Excel/PDF exports | 954e9ea |
| 10 Admin & security | Account deletion, personal data export, activity log, suspension, security events | ae86aa7 |
| 11 PWA | Localized manifest, icons, service worker caching only static assets and the offline page | 53dbe25 |
| 12 QA | Invented demo data, acceptance scenarios A–J, authorization sweep, docs | 105e4e0, b64d900 |

## Database tables

users, password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs,
workspaces, workspace_members, invitations, audit_logs, security_events, categories,
income_sources, goals, recurring_rules, plan_entries, plan_revisions, balance_adjustments,
month_closures, transactions, merchant_rules, goal_items, goal_funding_sources, goal_movements,
scenarios, scenario_changes, **import_batches, allowance_links, platform_settings, announcements,
announcement_dismissals**. Details in `docs/database.md`.

## Honest limitations / not done

- **PWA install needs HTTPS.** The service worker and the "install the app" card only work over
  HTTPS (or `localhost`). The worker could not be registered inside the desktop app's embedded
  browser; install on a real phone is not verified (needs a deployed HTTPS host).
- **Lighthouse** scores of the landing page were not measured (no Lighthouse in this setup).
- **Not run against a real server**: deployment and backup guides are written, not executed. The
  SMTP settings were tested with the `array`/`log` mailers only — no real mail server was used.
- **Scheduler**: the admin System page shows "Never" until `php artisan schedule:work` (or the
  cron line) runs.
- **Database backup** is a generic SQL dump built in PHP (no `mysqldump` dependency). It is fine
  for small and medium databases; very large ones should use `mysqldump` (docs/backup.md).
- The importer handles the layouts described in `docs/excel-import-strategy.md` (month grid and
  transaction table, FR/EN months). Unusual workbooks may need the CSV template.
- Monthly view edits a whole line per month; biweekly paychecks are edited through the recurring
  item, not cell by cell.
- CSP needs `'unsafe-eval'` for Alpine.js (bundled with Livewire) and `'unsafe-inline'` styles.
- Browser checks were done by hand in the desktop app's browser (desktop and 390 × 844); there are
  no automated end-to-end browser tests.

## What the owner needs to do

1. Keep MySQL running (start WAMP; a manually started `mysqld` stops at reboot).
2. Run `php artisan migrate` once to create the round 2 tables (already done on this machine).
3. Run the app: `php artisan serve` (or a WAMP virtual host) and `php artisan schedule:work`.
   Demo logins are in the README (invented data).
4. Log in as the demo admin, open **Admin → Settings**: set the real SMTP server (then "Send a test
   email"), the support email, and turn on "2FA required for admins" after enabling 2FA on your own
   account.
5. For installation on phones, deploy behind HTTPS (docs/deployment.md).
