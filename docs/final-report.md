# MyBudgetWay — build report

All work is in `C:\wamp64\www\budget`, committed to a **local** git repository (no remote, nothing
pushed). All data used in seeders and tests is invented.

## Results (after round 2 — see round 3 above for the current numbers)

- `php vendor/bin/pest` (MySQL `mybudgetway_test`): **281 passed, 0 failed, 2355 assertions**.
- `php vendor/bin/pint`: clean.
- `npm run build`: OK (CSS 65 kB, JS 378 kB / 132 kB gzip, Inter woff2 files).
- `php artisan route:list --except-vendor`: 129 application routes (163 with Fortify/Livewire).
- Checked in a browser at 390 × 844: app pages and every admin page, no horizontal widening,
  bottom bars stay fixed while scrolling.

## Round 3 — fixes for the 32 findings of the user test (13/20)

Report of the test: `docs/rapport-tests-utilisateur.md`. After round 3:
`php vendor/bin/pest` **340 passed, 0 failed (3,153 assertions)**, Pint clean, `npm run build` OK,
134 application routes. Every page of the app checked at 375 × 812 (no page wider than the
screen; simulation, apply preview and annual grid fit). Each finding has a regression test.

| # | Fix | Test |
|---|---|---|
| 1 | Allowance links are proposals: only the member, or an owner/admin, can propose; nothing is written in a personal space until the member accepts from their own account (mail + card in their personal space), choosing one of their own personal spaces; decline or unlink any time | `Planning/AllowanceConsentTest`: "a plain member cannot propose…", "nothing is written… until the member accepts", "the member can decline or unlink…" |
| 2 | Different currencies need an exchange rate at acceptance (prefilled 1.000000 with a warning, 6 decimals stored); amounts converted with brick/math half-up both ways; both amounts shown; rate editable later (future planned months re-synced, payments unchanged) | `AllowanceConsentTest`: "converts amounts with the accepted exchange rate…", "converts both ways with half-up rounding" |
| 3 | Onboarding creates open-ended monthly recurring items for income and every expense; horizon 24 months, extended daily by the scheduler | `Planning/ProjectionReliabilityTest`: "after onboarding, each of the next 24 months has income and expenses", "the scheduler extends the onboarding lines…" |
| 4 | "Why" list shows the top items plus an "Other differences" line so it always sums to the gap; engine sum checked with random data | `Unit/Engine/VarianceBreakdownPropertyTest` (150 random runs), `Insights/Round3DisplayTest` "finding 4…" |
| 5 | A recurring item on an already planned line asks "Replace the existing planned amount" (default) or "Add on top" (create and edit); replace removes manual entries with revisions or ends the other rule; onboarding re-run updates instead of duplicating; generation idempotent per rule and month | `ProjectionReliabilityTest`: five "finding 5" tests |
| 6 | Default categories keep a `system_key` and show in the viewer's language until renamed; existing defaults migrated | `Round3DisplayTest` "finding 6…" |
| 7 | Currency step in onboarding and in "Create space" (17 currencies, names in the user's language); CAD shown as "CA$" / "$ CA", USD as "US$"; changing the currency of a space with data needs a confirmation (amounts are not converted) | `Round3DisplayTest`: two "finding 7" tests |
| 8 | One money parser for every field (spaces, non-breaking spaces, comma or dot decimal, "1.234,56", leading minus or "−") | `Round3DisplayTest`: "finding 8" dataset (10 cases) + "Create workspace accepts -250,00" |
| 9 | Headline compares the projected month end with the planned month end ("Projected month end vs plan"); "actual so far" kept as a secondary line; planning figures get short sub-labels | `Round3DisplayTest`: two "finding 9" tests |
| 10 | Report status judged month by month (worst month + months listed); screen and CSV show the same actual balance (open and future months: actual so far) | `Insights/ReportsRound3Test`: two "finding 10" tests |
| 11 | Activity log in sentences (FR/EN), in the user's time zone (from the browser), grouped by day, repeats merged, paginated, filters by member and type; still no amounts | `Round3MediumTest`: two "finding 11" tests; `Identity/AccountTest` updated |
| 12 | Sign-ups: 20 per hour per network by default (admin setting) + 3 per hour per address; wait time in minutes | `Auth/RegistrationTest`: two "finding 12" tests |
| 13 | Simulation: one card per month on phones, wide table from 640 px; apply preview as cards too; all pages checked at 375 px | `Round3MediumTest` "finding 13…" |
| 14 | Import templates generated from the space's categories (user's language), real members and months from the start month | `Round3MediumTest` "finding 14…"; `Planning/ImportTest` updated |
| 15 | Quick-add category radios labelled with the category name; honeypot `display:none`, aria-hidden, tabindex −1, autocomplete off | `Round3UxTest` "finding 15…" |
| 16 | No "Shared" choice in personal spaces; recurring items belong to the owner | `ProjectionReliabilityTest` "finding 16…" |
| 17 | Quick-add total computed in the browser as you type; an error replaces it when the input is invalid | `Round3UxTest` "finding 17…"; `Ledger/TransactionTest` updated |
| 18 | Annual view hides months before the start, opens on the current month (sticky first column), save bar only after a change and with extra bottom space | `Round3UxTest` "finding 18/19…" |
| 19 | "Copy last month" only when that month exists (and refused by the server otherwise); "copy last year" likewise | `Round3UxTest` "finding 18/19…" |
| 20 | "Balance turns negative" banner keeps the minus sign | `Round3UxTest` "finding 20…" |
| 21 | Choosing a simulation template fills the name (browser) and the server names it after the template if left empty | `Round3UxTest` "finding 21…" |
| 22 | Invitation page says who invites, prefills the email on sign-up / login, and shows "signed in as" when logged in | `Round3UxTest` "finding 22/32…" |
| 23 | Language kept in a one-year cookie, used on guest pages after logout | `Round3MediumTest` "finding 23…" |
| 24 | Overview "Plan changes" merges consecutive changes by person/month/line and names the line | `Round3MediumTest` "finding 24…" |
| 25 | PDF with font subsetting: ~20 KB instead of 880 KB | `ReportsRound3Test` "the PDF export stays small" (< 150 KB) |
| 26 | Read-only notice on planning pages when plan changes are off for members | `Round3UxTest` "finding 26…" |
| 27 | Applying an open-ended change on a recurring line splits the rule (old amount until the month before, new from the start month) and regenerates future entries; changes with an end month only touch those months; preview and summary list rule changes; transactions untouched | `Scenarios/ScenarioRuleApplyTest` (4 tests incl. the month after the horizon and a scheduler run) |
| 28 | Closing the current month asks for confirmation; a transaction in a closed month warns and offers "Reopen and save" or "Save anyway" (month marked "to review") — forms and quick add | `Round3UxTest`: two "finding 28" tests; `Planning/PlanningTest` updated |
| 29 | Home page confirms the deletion; the "you own a shared space" block links to each space's Members page (transfer ownership) | `Round3UxTest` "finding 29…" |
| 30 | Platform admins land on /admin and get no automatic budget; "App" opens their spaces or "Create a space" | `Round3UxTest` "finding 30…" |
| 31 | Suspension message shows the support email from the admin settings (fallback text without one) | `Round3UxTest` "finding 31…"; `Auth/LoginTest` updated |
| 32 | An accepted invitation shows "Open the space" to its acceptor (or any member) | `Round3UxTest` "finding 22/32…" |

Known limits after round 3: the exchange rate is entered by hand (no rate feed, by design: no
external services); a set/add what-if change updates the recurring item only when one monthly
item drives the line (percentages work with any frequency and several items) — other cases still
change the months of the horizon only; the scenario name is prefilled in the browser (and
server-side when left empty).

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
