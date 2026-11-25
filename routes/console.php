<?php

use App\Modules\Identity\Services\AccountService;
use App\Modules\Ledger\Services\AutoPayService;
use App\Modules\Planning\Services\RecurringGenerator;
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

Schedule::command('mybudgetway:recurring')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('mybudgetway:autopay')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('mybudgetway:purge')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

// Heartbeat shown on the admin System page.
Schedule::call(fn () => Cache::forever('scheduler.last_run', now()->toIso8601String()))
    ->everyMinute()->name('scheduler-heartbeat');
