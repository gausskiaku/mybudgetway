<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Verifies that a server (e.g. shared cPanel hosting) can run the app:
 * PHP version and extensions, writable folders, database, APP_KEY, debug
 * off, mail, cron and HTTPS. Exit code 1 when something must be fixed.
 */
class DeployCheck extends Command
{
    protected $signature = 'app:deploy-check';

    protected $description = 'Check that this server is ready to run MyBudgetWay';

    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'fileinfo', 'gd', 'zip', 'intl', 'curl', 'dom'];

    /**
     * @return list<array{0: string, 1: string, 2: string}> [status ok|warn|fail, check, detail]
     */
    public function checks(): array
    {
        $rows = [];
        $add = function (string $status, string $check, string $detail = '') use (&$rows) {
            $rows[] = [$status, $check, $detail];
        };

        $add(version_compare(PHP_VERSION, '8.2.0', '>=') ? (version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'warn') : 'fail',
            'PHP version', PHP_VERSION.' (8.3 recommended, 8.2 minimum)');

        foreach (self::EXTENSIONS as $ext) {
            $add(extension_loaded($ext) ? 'ok' : 'fail', "PHP extension {$ext}");
        }
        $add(class_exists(\ZipArchive::class) && defined('ZipArchive::EM_AES_256') ? 'ok' : 'warn', 'Encrypted zip (backups)', 'needed only for the admin database backup');

        foreach (['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $dir) {
            $path = base_path($dir);
            $add(is_dir($path) && is_writable($path) ? 'ok' : 'fail', "Writable: {$dir}");
        }

        try {
            DB::connection()->getPdo();
            $add('ok', 'Database connection', DB::connection()->getDatabaseName());
            $add(DB::getSchemaBuilder()->hasTable('migrations') && DB::getSchemaBuilder()->hasTable('users') ? 'ok' : 'fail', 'Database tables', 'run: php artisan migrate --force');
        } catch (\Throwable $e) {
            $add('fail', 'Database connection', 'check DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD');
        }

        $add(str_starts_with((string) config('app.key'), 'base64:') ? 'ok' : 'fail', 'APP_KEY', 'run: php artisan key:generate');
        $add(! config('app.debug') ? 'ok' : (app()->environment('production') ? 'fail' : 'warn'), 'APP_DEBUG is off');
        $add(app()->environment('production') ? 'ok' : 'warn', 'APP_ENV=production', (string) app()->environment());

        $mailer = (string) config('mail.default');
        $add(in_array($mailer, ['log', 'array'], true) ? 'warn' : 'ok', 'Mail sending', $mailer.' (set SMTP in Admin > Settings > Email)');

        $last = Cache::get('scheduler.last_run');
        $fresh = $last && CarbonImmutable::parse($last)->gte(now()->subMinutes(5));
        $add($fresh ? 'ok' : 'warn', 'Cron (scheduler)', $last ? 'last run '.CarbonImmutable::parse($last)->diffForHumans() : 'never ran: add the cron line');

        $https = str_starts_with((string) config('app.url'), 'https://');
        $add($https ? 'ok' : 'fail', 'HTTPS', (string) config('app.url'));
        $add(! $https || config('session.secure') ? 'ok' : 'warn', 'Secure session cookie', 'SESSION_SECURE_COOKIE=true');

        return $rows;
    }

    public function handle(): int
    {
        $rows = $this->checks();
        $this->table(['', 'Check', 'Detail'], array_map(fn ($r) => [strtoupper($r[0]), $r[1], $r[2]], $rows));

        $fails = count(array_filter($rows, fn ($r) => $r[0] === 'fail'));
        $warns = count(array_filter($rows, fn ($r) => $r[0] === 'warn'));
        $fails ? $this->error("{$fails} problem(s) to fix, {$warns} warning(s).") : $this->info("Ready. {$warns} warning(s).");

        return $fails ? self::FAILURE : self::SUCCESS;
    }
}
