<?php

use Illuminate\Support\Facades\File;

/*
| Architecture rules.
| - The platform admin module never touches financial modules or tables.
| - The financial engine is pure PHP: no Eloquent, no HTTP, no facades.
*/

arch('admin and platform modules do not use financial modules')
    ->expect(['App\Modules\Admin', 'App\Modules\Platform'])
    ->not->toUse([
        'App\Modules\Planning',
        'App\Modules\Ledger',
        'App\Modules\Goals',
        'App\Modules\Scenarios',
        'App\Modules\Insights',
        'App\Modules\Engine',
    ]);

it('admin and platform sources never name a financial table', function () {
    $tables = ['transactions', 'plan_entries', 'plan_revisions', 'categories', 'income_sources', 'goals',
        'goal_movements', 'goal_items', 'goal_funding_sources', 'scenarios', 'scenario_changes',
        'balance_adjustments', 'recurring_rules', 'merchant_rules', 'month_closures'];

    // The encrypted backup (Platform\DatabaseBackup) dumps every table generically,
    // without naming any: it is the documented exception for 2FA admins.
    $files = array_merge(File::allFiles(app_path('Modules/Admin')), File::allFiles(app_path('Modules/Platform')));
    $views = File::allFiles(resource_path('views/admin'));

    foreach (array_merge($files, $views) as $file) {
        $code = $file->getContents();
        foreach ($tables as $table) {
            expect(preg_match("/['\"]{$table}['\"]/", $code))->toBe(0, "{$file->getFilename()} mentions {$table}");
        }
    }
});

arch('modules do not depend on the admin module')
    ->expect('App\Modules')
    ->not->toUse('App\Modules\Admin')
    ->ignoring('App\Modules\Admin');

arch('no debugging statements')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('the financial engine is framework-free')
    ->expect('App\Modules\Engine')
    ->not->toUse(['Illuminate', 'App\Modules\Planning', 'App\Modules\Ledger', 'App\Modules\Goals', 'App\Modules\Scenarios', 'App\Modules\Workspaces', 'App\Modules\Insights', 'DB', 'Carbon']);

it('the engine never casts money to float', function () {
    foreach (File::allFiles(app_path('Modules/Engine')) as $file) {
        expect(preg_match('/\(float\)|floatval\(|round\(/', $file->getContents()))->toBe(0, $file->getFilename());
    }
});
