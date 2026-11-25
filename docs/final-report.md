# MyBudgetWay — build report

All work is in `C:\wamp64\www\budget`, committed to a **local** git repository (no remote, nothing
pushed). All data used in seeders and tests is invented.

## Results (after round 2 — see round 7 below for the current numbers)

- `php vendor/bin/pest` (MySQL `mybudgetway_test`): **281 passed, 0 failed, 2355 assertions**.
- `php vendor/bin/pint`: clean.
- `npm run build`: OK (CSS 65 kB, JS 378 kB / 132 kB gzip, Inter woff2 files).
- `php artisan route:list --except-vendor`: 129 application routes (163 with Fortify/Livewire).
- Checked in a browser at 390 × 844: app pages and every admin page, no horizontal widening,
  bottom bars stay fixed while scrolling.

## Round 7 — user test round 5 (19/20), finishing

After round 7: `php vendor/bin/pest --parallel` **440 passed, 0 failed (4,086 assertions)**, Pint
clean, `npm run build` OK. The app database `mybudgetway` had the same row counts before and after
the suite (tester accounts kept); no `migrate:fresh` or seeder was run.

Browser check at 375 × 812 in a clean context: my own server on `127.0.0.1:8001`, whose cookies
are separate from `localhost`, so the tester's signed-in session was not touched. Admin Statistics
was checked as `admin@demo.test` (every card, period 30 days and 12 months, CSV download: 200,
`text/csv`, 113 lines). Onboarding was checked with a throwaway account `check-onboarding@demo.test`
(email confirmed through the local mail log), which I deleted afterwards (0 rows left).

| # | Finding | Fix | Test |
|---|---|---|---|
| 1 | An archived bonus showed "Prime 0,00 €" during its pause | An income with no recurring item running in the month (not started yet, or archived / paused then restored) and nothing planned is not listed in Planning; overview and reports only list planned lines, so it never appeared there | `Round7Test` "#1 …" |
| 2 | 4th goal tab cut off on a phone | The tab bar is one row of equal columns (icon over a short label: Aperçu, Postes, Fonds, Activité, Réglages; full name as the tooltip), so all five fit at 375 px with nothing to scroll | `Round7Test` "#2 …" + browser (no label cut) |
| 3a | Browser: onboarding spending rows were 60 px wider than the card at 375 px (cut-off amount fields) | Single grid column that cannot grow (`grid-cols-1`), smaller amount field | `Round7Test` "#3 …" + browser (row 307 px in a 309 px card) |
| 3b | Browser: the retention table needed sideways scrolling at 375 px | Compact table (short months, smaller text), no minimum width | `Round7Test` "#3 …" + browser (table 309 px = its box) |
| 3c | Browser: onboarding currency after choosing EUR | Verified on screen: the income, savings and opening-balance labels and every spending row switch to EUR live | browser |

## Round 6 — admin statistics and user test round 4 (18/20)

After round 6: `php vendor/bin/pest --parallel` and `php artisan test --parallel` **437 passed, 0 failed
(4,059 assertions)**, Pint clean, `npm run build` OK. Both runs left the app database
`mybudgetway` unchanged (same row counts before and after, the tester accounts sofia / ines / noah
@test.test kept). No `migrate:fresh` or seeder was run on the app database in this round (normal
migrations only).

| # | Finding / request | Fix | Test |
|---|---|---|---|
| Stats | Fuller admin statistics, counts only | Admin → Statistics (FR/EN, mobile first): accounts, active today / 7 / 30 days and stickiness, sign-ups per day / week / month with the trend, spaces by type, average members per shared space, invitations and acceptance rate, usage counts, feature adoption among active people, languages, currencies, contact messages, retention by sign-up month; period 7 / 30 / 90 days / 12 months; CSV export. `users.last_active_at` (at most every 5 min) and `user_activity_days` (user, day; no IP). Feature usage comes through a counts-only contract implemented on the financial side; the admin module still never names a financial table | `AdminStatisticsTest` (4), `ArchitectureTest` "admin statistics only receive counts…" |
| 1 | "Réserve réelle" 2 400 € in October 2027 for a 1 200 € bill | The planned release was added back on top of the reserve (bill counted twice). Actual reserve to date = set aside so far − really paid for the bill in the cycle; a future month shows "—" ("Réserve réelle à ce jour") | `Round6Test` "#1 …" (future month, current month, due month before/after payment), `Round5PlanningTest` updated |
| 2 | Personal amount stopped in December | Default "Every month from this month on" (a recurring item on the household line, mirrored into the member's income; a later change splits it from that month); other options kept; "Extend every month" on allowances planned only for some months | `Round6Test` "#2 …" (2 tests) |
| 3 | "Taxes foncières" flagged as a duplicate of "Logement" | Only true equivalents are matched to default categories (rent ↔ Logement, electricity / water ↔ Électricité et eau, internet / phone, personal amount); names matched by specific synonyms only | `Round6Test` "#3 …" |
| 4 | Onboarding showed "(CAD)" after choosing EUR | Every amount after the currency step shows the chosen currency, live | `Round6Test` "#4 …" |
| 5 | Texts / UI | Self-proposal: "Vous avez proposé…" (household wording when no proposer); an income that starts later is not listed with 0,00 before it starts; tab bars scroll without a visible scrollbar | `Round6Test` "#5 …" |
| 6 | Local database emptied | Cause in round 5: my own `migrate:fresh --seed`, not the tests. Guard re-checked: `phpunit.xml` forces the test database, no `.env.testing`, the guard runs in `createApplication()` (before `RefreshDatabase` migrates) and again on the live connection, a cached config stops the run; covered for `php artisan test` and `vendor/bin/pest`, proved by row counts | `TestDatabaseGuardTest` (2) |
| 7 | Scheduler locally | README: automatic payments, ECB rates, recurring extension and queued emails only happen while `php artisan schedule:work` runs locally (cron in production) | `Round6Test` "#7 …" |

## Round 5 — third user test (16/20): every finding fixed

After round 5: `php vendor/bin/pest` **423 passed, 0 failed (3,846 assertions)**, Pint clean,
`npm run build` OK. Checked in a browser at 375 × 812 (Planning, "+ Ajouter un poste" with the
icon and colour pickers, annual bills, catalogue and its confirmation, quick add "Mettre de côté",
Transactions, goal tabs, recurring cards, income "More" menu and archive sheet, Help & contact).
That check found two more bugs, fixed and tested (last two rows). Release zip rebuilt with
`scripts\build-release.ps1`.

| # | Finding | Fix | Test |
|---|---|---|---|
| 1 | Catalogue pre-ticked lines, including ones already in the plan | Nothing pre-ticked once the plan has lines (only on a brand-new empty plan); "Probably already in your plan: Logement" from system keys + FR/EN synonyms (accents ignored), unticked; typing an amount ticks the line; ticked lines without amount → "N lines would be created at 0", default = not created | `Round5PlanningTest` "#1 …" (3 tests) |
| 2 | Emergency fund pre-ticked created a 0 € goal "reached 100 %" | Never pre-ticked, hidden when one exists; a goal always has a positive target (emergency = 3 × essential spending, else 12 × the monthly amount, else refused); a target of 0 shows "no target yet", 0 %, never reached (reports too); migration gives existing 0-target goals a target | `Round5PlanningTest` "#2 …" (3 tests) |
| 3 | Yearly amount typed in the catalogue was lost | Yearly lines ask their due month (default: 12 months from now), create a yearly recurring item on that month and a provision; Recurring "Every year" offers "Spread with a monthly provision" (on by default); misleading help text replaced | `Round5PlanningTest` "#3 …" (3 tests) |
| 4 | Quick add: first Save failed "amount is required" | Root cause: the amount used a debounced live update, so a Save tapped within 250 ms reached the server first. The form now hands the typed amount (and merchant) to `save()`; the field is a plain deferred model | `Round5IncomeQuickAddTest` "#4 …" (2 tests) + browser |
| 5 | Provisions inconsistent and not counted | One model in the engine (`Provisions::schedule`, documented in `docs/financial-engine.md`): share = (target − planned reserve) ÷ months left (half-up), reserve carried, the bill paid from the reserve in its due month (release = min(reserve, planned bill)); lowers Left to assign and the planned/projected balances; own part in the variance breakdown (still exact). Planning: "Factures annuelles" (due month, this month's share, planned and actual reserve) + "Ajouter une facture annuelle" | `ProvisionsTest` (6 engine tests incl. 1 200 due October from April and from August), `Round5PlanningTest` "#5 …" (3 tests) |
| 6 | Reactivating an archived income asked nothing | "Réactiver" asks the resume month and amount (prefilled) and plans it again from that month; Archive and Delete moved apart into "Plus", each with a confirmation listing the consequences; the "active" box that reactivated silently is gone | `Round5IncomeQuickAddTest` "#6 …" (2 tests) |
| 7 | Contact: no visible success, no in-app help, admin inbox unclear | (a) back to #contact with the success above an empty form (errors too), scrolled into view; (b) "Aide et contact" in the menu and sidebar: short FAQ + form prefilled with name and email (same storage and limits); (c) admin inbox gives the reason (no address / mail not set up / server refused) with a link to the right settings and "Retry sending" | `Round5ContactTest` (3 tests) |
| 8 | Recurring list cramped on mobile | Cards: full name (wraps), amount, frequency, next date, auto badge; tabs Active / Ended (ended out of the way) | `Round5PlanningTest` "#8 …" |
| 9 | Goal page too long; "statut"; "100.00"; 20 icons before the amount | Goal page in tabs (Overview, Items, Funding, Movements, Settings; remembered; opens where an error is); "Statut"; amounts in the person's format; "+ Ajouter un poste": name, type, amount, repeat first, then "Personnaliser" (main category, icon, colour) collapsed | `Round5MinorTest` "#9 …" (2 tests) |
| 10 | Minor items | Income errors once (one error bag per form); put aside hides merchant and payment method; money put aside listed in Transactions with an "Épargne" badge and filter, never counted as spending; amounts in sheets in the person's format, chart axes in the page language; "chaque euro ou dollar" → the space's currency name; "Rechercher…"; no "Loisirs / Loisirs" | `Round5MinorTest` "#10 …" (4 tests), `Round5IncomeQuickAddTest` "#10 …" |
| 11 | "Applied … by —"; ECB text; long Planning; two month-end figures | Applied badge names who applied it ("vous" for oneself); rate text depends on its source (ECB prefilled vs manual 1,000000); lines with no budget and no spending behind "Afficher tout (N)"; one month-end headline + one line of explanation, the planned one secondary with an ⓘ explanation (Planning and dashboard) | `Round5MinorTest` "#11 …" (4 tests) |
| 12 | Automatic payment needs the scheduler | README (table of scheduled jobs) and HostPapa guide (step 9) say so; Admin → System shows a warning listing what stops when the scheduler has not run for 10 minutes | `Round5MinorTest` "#12 …" |
| Browser | A bill added today in an older space showed its whole reserve as already set aside | Provisioning starts in the month the bill is set up (`categories.provision_from`), never retroactively | `ProvisionsTest` "starts provisioning…", `Round5PlanningTest` "#5 a bill added today…" |
| Browser | Quick add Save did nothing after the #4 change (`$refs` not visible from the form) | The form reads `#qa_amount` itself; verified at 375 px: put aside → goal → amount → Save works the first time | `Round5IncomeQuickAddTest` "#4 …" + browser |

Not changed on purpose: the planner's next steps listed below (debts, net worth, variable income,
couple rules, surplus order) are still outside this round.

## Round 4 — second user test (17/20), owner feedback, planner review, contact, rates, hosting

After round 4: `php vendor/bin/pest` **383 passed, 0 failed (3,574 assertions)**, Pint clean,
`npm run build` OK, 151 application routes. New and changed pages checked at 375 × 812 (no page
wider than the screen). Release zip: `dist\mybudgetway-<date>.zip` (built by
`scripts\build-release.ps1`, about 20 MB).

| Item | Fix | Test |
|---|---|---|
| A | Applied scenario: status, date, who; "Applied on … by …" badge and the list of changes; Apply hidden; preview redirects; second apply refused (guard + row lock); "Duplicate as a new scenario" | `Round4FixesTest` "A: …" |
| B | Top banner uses the same figure and wording as the card (projected month end vs plan); one banner, others in "N more alerts" | `Round4FixesTest` "B: …" |
| C | No "Shared" in personal spaces anywhere (quick add, transactions, income, goals, import, recurring; server forces the owner); quick-add Save has a name | `Round4FixesTest` "C: …" |
| D | Annual grid in the user's number format (2 400,00 / 2,400.00), wider columns | `Round4FixesTest` "D: …" |
| E | One named rate limiter per action (counters no longer shared); translated 429 page with minutes | `Round4FixesTest` "E: …" |
| F | Pending allowance proposals: badge in the header/sidebar and dismissible card on every space overview | `Round4FixesTest` "F: …" |
| G | "next 24 months"; French elision (d’octobre, d’avril, d’août) for every translated phrase; no CSS title case on French sentences | `Round4FixesTest` "G: …" |
| H | No email in invitation URLs; sign-up/login prefilled from the invitation kept in the session | `Round4FixesTest` "H: …", `Round3UxTest` updated |
| Owner 1 | Space switcher check 16 px; every icon without a size gets 20 px | `Round4OwnerTest` "…icons small" |
| Owner 2 | Income: archive from a month (hidden from planning from then, history kept), restore, delete only if never received; categories: delete only without transactions | `Round4OwnerTest` "archives an income…" |
| Owner 3 | An income needs an amount and a start date (irregular = one planned month) | same test |
| Owner 4 | "Change the amount from a month" on any line (raise, rent increase): recurring item split, manual line turned into a recurring item, earlier months unchanged | two `Round4OwnerTest` tests |
| Owner 5, 10 | Catalogue of ~50 common lines in 13 groups (FR/EN), most common pre-ticked, rename inline, amounts, monthly/annual, own lines; "+ Ajouter un poste" (one line: name, type, parent, icon, colour, essential, amount, scope) on monthly and annual planning; empty-month hint | `Round4OwnerTest` "adds an expense line…", "builds a plan from the catalogue…" |
| Owner 6 | Savings are their own line type; "Mettre de côté" in quick add (goal contribution); one-off income can save part of it | `Round4OwnerTest` "puts money aside…" |
| Owner 7 | "Every month (recurring)" is the default when adding a line; "Automatic payment" on recurring items: recorded on its date by the scheduler, labelled "auto", once per entry even if deleted | `Round4OwnerTest` "records automatic payments…" |
| Owner 8 | Transactions per page 25/50/100, remembered per user | `Round4OwnerTest` "remembers the transactions page size…" |
| Owner 9 | Sheets: sticky header and Save button, one scroll area, thin scrollbars; every form gets a one-time token and is disabled with a spinner after submit; server guard: the same token twice = one record | `Round4OwnerTest` "creates a record only once…" |
| Planner 1 | Savings rate (dashboard, reports), savings step in onboarding, "Reste à attribuer" with "send to a goal" | `Round4PlannerTest` (3 tests) |
| Planner 2 | Emergency-fund goal: target = essential monthly × 3/6 months, "covers X months"; needs / wants / savings vs 50/30/20 in reports | `Round4PlannerTest` (2 tests) |
| Planner 3 | Sinking funds: yearly amount → monthly provision (or remaining ÷ months to the due month), reserve, alert within 60 days of the bill | `Round4PlannerTest` "provisions yearly bills…" |
| Planner 4 | "Goal behind schedule" alert; what-if templates job loss, birth (3 changes), mortgage renewal | `Round4PlannerTest` (2 tests) |
| Contact | Landing section #contact (FR/EN) + nav/footer links; honeypot, minimum fill time, per-IP and per-address limits; stored encrypted, then emailed (contact address setting, fallback support); admin inbox (handled, delete); content never logged | `ContactTest` (6 tests) |
| Rates | Daily ECB rates from Frankfurter (codes only, timeouts, fallback URL, silent manual mode), `exchange_rates` table, cross rates via EUR, XOF/XAF peg, admin toggle, Refresh now + last update; allowance acceptance prefilled "ECB rate of <date>" | `ExchangeRatesTest` (6 tests, Http::fake) |
| Hosting | Queue processed by the scheduler (one cron line), `app:deploy-check`, one-time web installer (token, auto-disabled), `.env.production.example`, deny-all `.htaccess`, plan B `deploy/sous-dossier/index.php`, https links, `scripts/build-release.ps1`, guide `docs/deploiement-hostpapa.md` | `DeploymentTest` (5 tests) |

PHP: production needs **8.2 or later** (only the dev tool Pint needs 8.3); 8.3 recommended.

### Next steps from the planner review (not in round 4's scope)

5. Debts (balances, rates, avalanche vs snowball, debt-to-income ratio).
6. Net worth page and "my bank shows X" reconciliation.
8. Variable income (prudent base amount from history, range, surplus to a buffer).
9. Couple contribution rules (50/50, pro rata, fixed) and the balance to settle.
10. Priority order for a surplus (starter cushion, expensive debt, emergency fund, goals).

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
