<?php

use App\Modules\Identity\Services\AccountService;
use App\Modules\Ledger\Services\AutoPayService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Platform\ExchangeRates;
use App\Modules\Platform\OpenSourceStats;
use App\Modules\Platform\StorageCleaner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('mybudgetway:recurring', function (RecurringGenerator $generator) {
    $count = $generator->extendAll();
    $this->info("Planned entries created: {$count}");
})->purpose('Extend recurring rules into planned entries (idempotent)');

Artisan::command('mybudgetway:purge', function (AccountService $accounts) {
    $count = $accounts->purge();
    $this->info("Workspaces permanently erased: {$count}");
})->purpose('Erase workspaces deleted more than 30 days ago');

Artisan::command('mybudgetway:autopay', function (AutoPayService $autopay) {
    $this->info('Automatic payments recorded: '.$autopay->run());
})->purpose('Record the transactions of recurring items set to automatic payment');

Artisan::command('mybudgetway:rates', function (ExchangeRates $rates) {
    $this->info('Exchange rates stored: '.$rates->refresh());
})->purpose('Fetch the daily ECB reference rates (Frankfurter); silent on failure');

Artisan::command('mybudgetway:clean', function (StorageCleaner $cleaner) {
    foreach (array_filter($cleaner->run()) as $what => $count) {
        $this->info("Deleted, {$what}: {$count}");
    }
})->purpose('Delete leftover files: old logs, sessions, expired cache, temporary files, old backups');

Schedule::command('mybudgetway:recurring')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('mybudgetway:autopay')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('mybudgetway:rates')->dailyAt('17:00')->withoutOverlapping();
Schedule::command('mybudgetway:purge')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('mybudgetway:clean')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

// GitHub keeps clones and visits for 14 days: read them daily so none are lost.
Schedule::call(function (OpenSourceStats $stats) {
    if ($stats->enabled()) {
        $stats->forget();
        $stats->get();
    }
})->dailyAt('04:00')->name('open-source-stats');

// Heartbeat shown on the admin System page.
Schedule::call(fn () => Cache::forever('scheduler.last_run', now()->toIso8601String()))
    ->everyMinute()->name('scheduler-heartbeat');

// Shared hosting (no long-running worker): queued jobs are processed by the
// scheduler every minute, then the worker stops.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()->withoutOverlapping()->name('queue-from-cron');
