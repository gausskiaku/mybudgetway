# Production deployment

Target: any typical Laravel host (VPS with Nginx/Apache + PHP-FPM, or a managed panel such as
Laravel Forge or Ploi). Nothing in this guide has been executed against a real server yet.

## Server

- PHP 8.3+ with pdo_mysql, mbstring, openssl, intl, bcmath, fileinfo, zip, gd (sodium recommended)
- MySQL 8+ (InnoDB), a dedicated database user with rights on one database only
- HTTPS certificate (e.g. Let's Encrypt). The PWA and secure cookies require HTTPS.
- Document root = the `public/` folder only.
- Node is needed only to build assets (can be done in CI and uploaded).

## Steps

```bash
git clone <your private repository> mybudgetway && cd mybudgetway
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

Edit `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://budget.example.com
DB_*=...
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp   (+ MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS)
LOG_LEVEL=warning
```

```bash
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Do **not** run the demo seeder in production.

Scheduler (one cron line):

```
* * * * * cd /path/to/mybudgetway && php artisan schedule:run >> /dev/null 2>&1
```

It runs `mybudgetway:recurring` (02:00), `mybudgetway:purge` (03:00) and `auth:clear-resets`.

Queue: mail is sent synchronously by default. For a queue, set `QUEUE_CONNECTION=database` and run
`php artisan queue:work` under a supervisor.

Create the first platform admin:

```bash
php artisan tinker --execute="App\Modules\Identity\Models\User::where('email','you@example.com')->update(['platform_role' => 'admin']);"
```

## Updating

```bash
php artisan down
git pull && composer install --no-dev --optimize-autoloader && npm ci && npm run build
php artisan migrate --force && php artisan optimize
php artisan up
```

Bump `VERSION` in `public/sw.js` when the offline page changes.
