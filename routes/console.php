<?php

use App\Modules\Planning\Services\RecurringGenerator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('mybudgetway:recurring', function (RecurringGenerator $generator) {
    $count = $generator->extendAll();
    $this->info("Planned entries created: {$count}");
})->purpose('Extend recurring rules into planned entries (idempotent)');

Schedule::command('mybudgetway:recurring')->dailyAt('02:00')->withoutOverlapping();
