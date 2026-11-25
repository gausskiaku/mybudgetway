# MyBudgetWay

*Your money. Your plans. Your way.*

A personal and household budgeting PWA: plan each month, record what really happens,
and see your planned, actual and projected cumulative balance at a glance.
Laravel 12 · PHP 8.3 · MySQL 8+ · Blade · Tailwind CSS 4 · Alpine.js · Livewire 3 ·
Fortify · brick/money · Chart.js · Pest. French and English.

- Financial calculations: [docs/financial-engine.md](docs/financial-engine.md)
- Database: [docs/database.md](docs/database.md)
- Security and privacy: [docs/security.md](docs/security.md)
- Production deployment: [docs/deployment.md](docs/deployment.md)
- Backups and recovery: [docs/backup.md](docs/backup.md)
- Excel migration strategy: [docs/excel-import-strategy.md](docs/excel-import-strategy.md)
- Build reports: [docs/phase-2-report.md](docs/phase-2-report.md), [docs/final-report.md](docs/final-report.md)

## Install on Windows with WAMP (step by step)

### 1. Requirements

| Tool | Version | Where |
|---|---|---|
| PHP (CLI) | 8.3 or newer | WAMP ships `C:\wamp64\bin\php\php8.3.x`; put that folder first in your `PATH` (or call it by full path) |
| PHP extensions | pdo_mysql, mbstring, openssl, intl, bcmath, fileinfo, zip, gd | Enable in WAMP: left-click the tray icon → PHP → PHP extensions. `sodium` is optional |
| Composer | 2.x | https://getcomposer.org/download/ (Windows installer) |
| Node.js + npm | 20 LTS or newer | https://nodejs.org |
| MySQL | 8.0 or newer (WAMP's MySQL 9.1 works) | WAMP |
| Git | optional | https://git-scm.com/download/win |

Check with:

```powershell
php -v
php -m
composer --version
node -v
npm -v
```

### 2. Start MySQL

Start WAMP (tray icon turns green). If you prefer not to run all of WAMP, you can start only MySQL.

### 3. Get the dependencies

```powershell
cd C:\wamp64\www\budget
composer install
npm install
npm run build
```

`npm run build` compiles CSS/JS and the self-hosted Inter font into `public/build`.
Nothing is ever loaded from a CDN.

### 4. Configure `.env`

```powershell
copy .env.example .env
php artisan key:generate
```

Defaults in `.env.example` match WAMP: MySQL on `127.0.0.1:3306`, user `root`, empty password,
database `mybudgetway`, mail driver `log` (verification and invitation emails are written to
`storage/logs/laravel.log` instead of being sent).

### 5. Create the databases

In phpMyAdmin (http://localhost/phpmyadmin) or with the MySQL client:

```sql
CREATE DATABASE mybudgetway CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE mybudgetway_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 6. Create the tables and the demo data

```powershell
php artisan migrate --seed
```

The seeder creates **invented** demo data only (no real person, amount or merchant):

| Email | Password | What |
|---|---|---|
| `alex@demo.test` | `demo-password-1` | Personal space + owner of the household "Budget du ménage" (French UI) |
| `sam@demo.test` | `demo-password-1` | Personal space + member of the household (English UI) |
| `admin@demo.test` | `demo-password-1` | Platform administrator (`/admin`), no financial access |

Use `php artisan migrate --force` (without `--seed`) on a real installation.

### 7. Run it

Simplest:

```powershell
php artisan serve
```

then open http://127.0.0.1:8000.

Or with a WAMP virtual host: WAMP tray → Your VirtualHosts → VirtualHost Management, name
`mybudgetway.test`, path `C:/wamp64/www/budget/public`, restart DNS, and set
`APP_URL=http://mybudgetway.test` in `.env`.

Scheduled jobs run with:

```powershell
php artisan schedule:work
```

**Locally, automatic payments, ECB exchange rates, the extension of recurring items and queued
emails only happen while `php artisan schedule:work` runs**: keep it open in a second terminal next
to `php artisan serve`. In production the same jobs run from one cron line (below).

**Automatic deployment (GitHub → tests → HostPapa, no terminal on the host):** see
[docs/mise-en-ligne-automatique.md](docs/mise-en-ligne-automatique.md) (GitHub secrets, first upload, what to do
when it fails).

On a server: one cron line `* * * * * php artisan schedule:run` (see docs/deployment.md and,
for HostPapa, docs/mise-en-ligne-automatique.md, section 3). **Without it, these do not happen:**

| Job | When | Without the scheduler |
|---|---|---|
| Recurring items extended (24 months ahead) | daily 02:00 | plans stop after the horizon |
| **Automatic payments** ("Paid automatically" recurring items recorded on their date) | daily 06:00 | nothing is recorded automatically |
| ECB exchange rates | daily 17:00 | allowance rates are not prefilled |
| Queued emails | every minute | invitations and contact emails wait |
| Purge of deleted spaces (30 days), expired reset tokens | daily | data kept longer |

**Admin → System** shows the last run and a warning when the scheduler has not run for 10 minutes.

### 8. Run the tests

The tests use the separate `mybudgetway_test` database and **never touch the app database
`mybudgetway`**: `phpunit.xml` forces `DB_DATABASE=mybudgetway_test` (`force="true"`), and
`tests/TestCase.php` stops the run before anything happens if the connected database name does
not end in `_test` (parallel runs use `mybudgetway_test_test_1`, `_2`…) or if a cached config
exists (`bootstrap/cache/config.php` would override `phpunit.xml`). Clear the config cache first.
Xdebug slows the tests down a lot; turn it off for the run:

```powershell
php artisan config:clear
$env:XDEBUG_MODE='off'; php vendor/bin/pest --parallel
```

Note: `php artisan migrate:fresh --seed` on the app database **does** reset it to the demo data
(test accounts created by hand are lost); use it only on purpose.

Code style: `php vendor/bin/pint --test` (or `pint` to fix). Routes: `php artisan route:list`.

## Project layout

```
app/Modules/
  Shared/      tenancy (CurrentWorkspace, BelongsToWorkspace), audit, security headers, locale, money parsing
  Identity/    user, Fortify actions, settings, account deletion, personal data export
  Workspaces/  workspaces, members, roles, invitations, policies, isolation middleware
  Engine/      pure financial engine (no Laravel): chains, alerts, variance, goals, warnings
  Planning/    categories, income sources, plan entries + revisions, recurring rules, closing, adjustments
  Ledger/      transactions, quick add (Livewire), income received, merchant memory
  Goals/       goals, contributions, project items, funding sources
  Scenarios/   what-if scenarios (Livewire builder), compare, apply
  Insights/    LedgerReader (DB → engine), dashboard, reports, exports, onboarding
  Admin/       platform administration: users, settings forms, announcements, system (no financial access, arch-tested)
  Platform/    platform settings store, branding (translator, logo/icon), maintenance, registration gate,
               feature toggles, announcements, encrypted DB backup
resources/views, lang/{fr,en}, tests/{Unit,Feature,Arch}
```

## Platform administration

Log in with a platform admin account (demo: `admin@demo.test`) and open **/admin**. On a phone
the admin area has a Menu button (top left) and a fixed bottom bar (Overview, Users, Settings,
System).

- **Settings**: branding (name, tagline, logo, app icon, accent colour, support email), email
  (SMTP + test email), maintenance mode (with a one-time bypass link), registration & access,
  languages & formats, feature toggles, legal pages (Markdown), landing page content.
  Saved values override `.env`; secrets are stored encrypted and never shown again.
- **Announcements**: banners or popups with dates, audience and "show once".
- **Users**: search, suspend, resend verification, force a new password, promote/demote, delete.
- **System**: health, scheduler heartbeat, disk space, caches, encrypted database backup
  (requires two-step verification), security events, admin log.

The admin area never shows budgets, amounts or transactions (see docs/security.md).
The "install the app" prompt and the service worker need HTTPS (or `localhost`).
