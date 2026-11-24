# MyBudgetWay — build report (Phases 2 to 12)

All work is in `C:\wamp64\www\budget`, committed to a **local** git repository (no remote, nothing
pushed). All data used in seeders and tests is invented.

## Results

- `php vendor/bin/pest` (MySQL `mybudgetway_test`): **223 passed, 0 failed, 1463 assertions**.
- `php vendor/bin/pint --test`: passed.
- `npm run build`: OK (CSS 56.6 kB, JS 378 kB / 132 kB gzip, Inter woff2 files).
- `php artisan route:list --except-vendor`: 91 application routes (125 with Fortify/Livewire).

## What was built, by phase

| Phase | Content | Commit |
|---|---|---|
| 2 Foundation | Auth, verification, workspaces, roles, invitations, isolation, i18n, design system, navigation, admin stub | e278452 |
| 3 Engine | Pure engine with brick/money: planned/actual/projected chains, category alerts 80/100 + Unplanned, variance breakdown (always sums to the gap), goal ETA, warnings; spec cases 1–14, 18 and Scenarios E, F, G as tests | 1909674 |
| 4 Planning | Categories/subcategories, income sources, plan entries with append-only revisions and "original plan", monthly + annual views over the same entries (fill right, copy month, copy year), opening balance, balance adjustments, month closing, `LedgerReader` (DB → engine), default categories per language, Scenario D | c2fbf00 |
| 5 Tracking | One transactions table, quick add (Livewire, `12+8+30`, recent categories first, merchant suggestion), income received (Scenario F) / cancelled, search and filters, member attribution, merchant memory, edit/duplicate, soft delete with undo | 83ac4ec |
| 6 Dashboard | Planned/Actual/Projected timeline (Chart.js bundled locally), month explanations in words, budget status, warnings shown once, planned-vs-actual explanation, expected income with "Received", goals, recent activity and plan changes, period picker (month, year, custom), 3-question onboarding | ce8099c |
| 7 Goals + recurring | Goals with contributions/withdrawals, ETA and required monthly, monthly plan via a savings rule, pause/complete, project items (who paid), funding sources (confirmed/possible, not-financed gap), private images; recurring rules (weekly, biweekly, twice monthly, monthly, quarterly, yearly) with idempotent generation and a daily command | b5e641b |
| 8 What-if | Scenarios as deltas over the plan, same engine, templates, live Livewire builder (chart updates as you type), compare up to 3, apply with the exact diff and confirmation (revisions tagged, transactions untouched) | cbc662d |
| 9 Reports | Monthly/annual/custom report, by category, by member, savings, last-year comparison, charts; CSV (transactions, summary), Excel (4 sheets), PDF | 954e9ea |
| 10 Admin & security | Account deletion (transfer rule, 30-day purge command), personal data export (Excel), activity log for owners/admins; admin already had users, suspension, metadata, security events, health | ae86aa7 |
| 11 PWA | Localized manifest, PNG/SVG icons, service worker caching only static assets and the offline page | 53dbe25 |
| 12 QA | Invented household demo data, acceptance scenarios A–J, authorization sweep, cleanup, browser checks, docs | 105e4e0 + docs commit |

## Database tables

users, password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs,
workspaces, workspace_members, invitations, audit_logs, security_events, categories,
income_sources, goals, recurring_rules, plan_entries, plan_revisions, balance_adjustments,
month_closures, transactions, merchant_rules, goal_items, goal_funding_sources, goal_movements,
scenarios, scenario_changes. Details in `docs/database.md`.

## Main files and folders

`app/Modules/{Shared,Identity,Workspaces,Engine,Planning,Ledger,Goals,Scenarios,Insights,Admin}`,
`app/Providers`, `bootstrap/app.php`, `routes/{web,workspace,console}.php`,
`database/{migrations,factories,seeders}`, `resources/{css,js,views}`, `lang/{fr,en}` (+ JSON),
`public/{sw.js,icons}`, `tests/{Unit,Feature,Arch,Helpers}`, `docs/`, `README.md`.

## Honest limitations / not done

- **Excel importer**: designed (`docs/excel-import-strategy.md`) but not implemented, as scheduled
  "after V1 core" in the design. No `import_batches` table yet.
- **Service worker** could not be registered inside the desktop app's embedded browser ("unknown
  error when fetching the script"); `sw.js` is served correctly and its rules are tested
  statically. Install on a real phone over HTTPS is not verified (needs a deployed HTTPS host).
- **Not run against a real server**: deployment and backup guides are written, not executed.
- **Allowance link** between household and personal spaces (V1.1 in the design) is not built.
- Admin "platform settings" and transaction counts in admin statistics are not provided (counts
  would require reading financial tables, which the admin module is not allowed to do).
- Monthly view edits a whole line per month; per-occurrence editing of biweekly paychecks is done
  through the recurring item (change from this month on), not cell by cell.
- CSP needs `'unsafe-eval'` for Alpine.js (bundled with Livewire) and `'unsafe-inline'` styles.
- Browser checks were done in the desktop app's browser at desktop and phone sizes; no automated
  end-to-end browser tests.

## What the owner needs to do

1. Keep MySQL running (start WAMP; a manually started `mysqld` from this session stops at reboot).
2. Optional: enable the `sodium` PHP extension in WAMP.
3. Run the app: `php artisan serve` (or a WAMP virtual host) and `php artisan schedule:work` for
   recurring generation and purges. Demo logins are in the README (invented data).
4. Before real use: set a real SMTP server in `.env` (verification and invitation emails are only
   written to `storage/logs/laravel.log` today), and decide on hosting (docs/deployment.md).
