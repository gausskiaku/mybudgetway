<?php

use App\Modules\Insights\Statistics\FeatureUsageCounts;
use App\Modules\Platform\Contracts\UsageCounts;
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
        'App\Modules\Debts',
        'App\Modules\Circles',
        'App\Modules\Wealth',
        'App\Modules\Household',
        'App\Modules\Scenarios',
        'App\Modules\Insights',
        'App\Modules\Engine',
    ]);

it('admin and platform sources never name a financial table', function () {
    $tables = ['transactions', 'plan_entries', 'plan_revisions', 'categories', 'income_sources', 'goals',
        'goal_movements', 'goal_items', 'goal_funding_sources', 'scenarios', 'scenario_changes',
        'balance_adjustments', 'recurring_rules', 'merchant_rules', 'month_closures', 'debts', 'debt_payments',
        'debt_schedules', 'assets', 'asset_values', 'reconciliations', 'split_shares', 'household_settlements', 'circles', 'circle_movements'];

    // The encrypted backup (Platform\DatabaseBackup) dumps every table generically,
    // without naming any: it is the documented exception for 2FA admins.
    $files = array_merge(File::allFiles(app_path('Modules/Admin')), File::allFiles(app_path('Modules/Platform')));
    $views = File::allFiles(resource_path('views/admin'));

    foreach (array_merge($files, $views) as $file) {
        // The user guide only lists topic names, it reads no table.
        if ($file->getFilename() === 'Guide.php') {
            continue;
        }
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
    ->not->toUse(['Illuminate', 'App\Modules\Wealth', 'App\Modules\Household', 'App\Modules\Debts', 'App\Modules\Circles', 'App\Modules\Planning', 'App\Modules\Ledger', 'App\Modules\Goals', 'App\Modules\Scenarios', 'App\Modules\Workspaces', 'App\Modules\Insights', 'DB', 'Carbon']);

it('the engine never casts money to float', function () {
    foreach (File::allFiles(app_path('Modules/Engine')) as $file) {
        expect(preg_match('/\(float\)|floatval\(|round\(/', $file->getContents()))->toBe(0, $file->getFilename());
    }
});

it('admin statistics only receive counts: no money or text column, no row read, no sum or average', function () {
    // Feature usage is counted on the financial side and handed to the admin as integers.
    $counts = File::get(app_path('Modules/Insights/Statistics/FeatureUsageCounts.php'));
    $code = preg_replace('#/\*.*?\*/#s', '', $counts);   // the docblock may explain the rule
    foreach (['amount', 'balance', 'target', 'description', 'note', 'merchant', "'name'", '->sum(', '->avg(', '->min(', '->max(',
        '->pluck(', '->value(', '->first(', '->get(', '->select(\'', 'SUM(', 'AVG(', 'MIN(', 'MAX('] as $forbidden) {
        expect(stripos($code, $forbidden))->toBeFalse("FeatureUsageCounts uses {$forbidden}");
    }
    // Every query it runs ends in count(): one count() per DB::table().
    expect(substr_count($code, '->count()'))->toBe(substr_count($code, 'DB::table('));
    expect(app(UsageCounts::class))->toBeInstanceOf(FeatureUsageCounts::class);

    // The admin statistics never name a money or text column.
    foreach ([app_path('Modules/Admin/Statistics.php'), app_path('Modules/Admin/Http/Controllers/StatisticsController.php'), resource_path('views/admin/statistics.blade.php')] as $file) {
        $src = preg_replace('#/\*.*?\*/#s', '', File::get($file));
        foreach (['amount', 'balance', 'merchant', "'description'", "'note'", 'target_'] as $forbidden) {
            expect(stripos($src, $forbidden))->toBeFalse(basename($file)." mentions {$forbidden}");
        }
    }
});
