# MyBudgetWay

*Your money. Your plans. Your way.*

Une application de budget calme et privée, pour soi, à deux ou en famille. Vous prévoyez le mois,
vous notez ce qui arrive vraiment, et MyBudgetWay vous montre où vous allez atterrir.

A calm, private budgeting app for yourself, your couple or your family. Plan the month, record
what really happens, and see where you will land.

- **Version en ligne / Online version**: <https://budget.surmyway.com> (gratuite / free)
- **Licence / Licence**: [AGPL-3.0](LICENSE), logiciel libre / free software
- Français et anglais / French and English

---

## Installer chez vous

Vous voulez garder vos chiffres sur votre ordinateur ou votre serveur ? C'est fait pour ça.

**Ce qu'il vous faut** : [Docker Desktop](https://www.docker.com/products/docker-desktop/)
(Windows, Mac ou Linux) et [Git](https://git-scm.com/downloads). Rien d'autre : PHP, MySQL et
le reste sont inclus.

**1. Téléchargez le code**

```bash
git clone https://github.com/gausskiaku/mybudgetway.git
cd mybudgetway
```

(Sans Git : bouton vert **Code** → **Download ZIP** sur GitHub, puis décompressez.)

**2. Lancez-le**

```bash
docker compose up -d
```

La première fois prend quelques minutes (téléchargement et préparation). Ensuite, quelques secondes.

**3. Créez votre compte administrateur**

```bash
docker compose logs app
```

Ouvrez le lien qui commence par `http://localhost:8080/install/...`, puis remplissez le formulaire.
Ce lien ne fonctionne qu'une seule fois.

C'est tout : l'application est sur <http://localhost:8080>.

### Bon à savoir

- **Vos données** restent dans Docker, sur votre machine (volumes `database` et `storage`).
  Elles survivent aux redémarrages et aux mises à jour.
- **Arrêter** : `docker compose down`. **Relancer** : `docker compose up -d`.
- **Mettre à jour** : `git pull` puis `docker compose up -d --build`.
- **Juste pour essayer** avec des comptes de démonstration : `DEMO_DATA=true docker compose up -d`
  (connexion `alex@demo.test` / `demo-password-1`).
- **Changer les mots de passe ou le port** : copiez `.env.docker.example` en `.env.docker`
  et modifiez-le **avant** le premier lancement.
- **Courriels** : par défaut, ils ne partent pas, ils sont écrits dans `docker compose logs app`.
  Pour les envoyer vraiment, ajoutez votre serveur SMTP dans `.env.docker` (ou dans
  Admin → Paramètres → Courriel).
- **Sur Internet** (pas seulement chez vous) : placez l'app derrière HTTPS (Caddy, Traefik,
  nginx…), mettez `APP_URL=https://votre-domaine` et `SESSION_SECURE_COOKIE=true`.
- **Sauvegarde** : Admin → Système → Sauvegarde chiffrée de la base. Gardez aussi le fichier
  `storage/app/docker/app_key` du volume : sans lui, les données chiffrées sont illisibles.

---

## Run it yourself

Want to keep your numbers on your own computer or server? That's what this is for.

**You need**: [Docker Desktop](https://www.docker.com/products/docker-desktop/) (Windows, Mac or
Linux) and [Git](https://git-scm.com/downloads). Nothing else: PHP, MySQL and the rest are included.

```bash
git clone https://github.com/gausskiaku/mybudgetway.git
cd mybudgetway
docker compose up -d
docker compose logs app     # open the http://localhost:8080/install/... link it shows
```

The first start takes a few minutes. The install link creates your administrator account and
works only once. The app then lives at <http://localhost:8080>.

- **Your data** stays in Docker volumes on your machine and survives restarts and updates.
- **Stop**: `docker compose down`. **Start**: `docker compose up -d`.
- **Update**: `git pull`, then `docker compose up -d --build`.
- **Just trying it out** with demo accounts: `DEMO_DATA=true docker compose up -d`
  (log in as `alex@demo.test` / `demo-password-1`).
- **Passwords, port, email (SMTP)**: copy `.env.docker.example` to `.env.docker` and edit it
  **before** the first start. Without SMTP, emails are only written to the logs.
- **On the internet**: put it behind HTTPS (Caddy, Traefik, nginx…), set
  `APP_URL=https://your-domain` and `SESSION_SECURE_COOKIE=true`.
- **Backups**: Admin → System → encrypted database backup. Also keep
  `storage/app/docker/app_key` from the volume: without it, encrypted data cannot be read.

---

## Licence

MyBudgetWay is free software under the [GNU Affero General Public License v3.0](LICENSE).
In short: you can use, study, change and share it. If you change it and let other people use
your version (including as a website), you must share your changes under the same licence.

Security issues: please read [SECURITY.md](SECURITY.md) and do not open a public issue.

---

## For developers

Laravel 12 · PHP 8.3 · MySQL 8+ · Blade · Tailwind CSS 4 · Alpine.js · Livewire 3 ·
Fortify · brick/money · Chart.js · Pest.

- Financial calculations: [docs/financial-engine.md](docs/financial-engine.md)
- Database: [docs/database.md](docs/database.md)
- Security and privacy: [docs/security.md](docs/security.md)
- Production deployment: [docs/deployment.md](docs/deployment.md)
- Backups and recovery: [docs/backup.md](docs/backup.md)
- Excel migration strategy: [docs/excel-import-strategy.md](docs/excel-import-strategy.md)
- Build reports: [docs/phase-2-report.md](docs/phase-2-report.md), [docs/final-report.md](docs/final-report.md)


### Install on Windows with WAMP (step by step)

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
