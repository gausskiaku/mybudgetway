<?php

use App\Modules\Platform\StorageCleaner;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;

it('deletes only the leftovers, and keeps the three latest deployment backups', function () {
    $root = str_replace('\\', '/', sys_get_temp_dir()).'/mbw-clean-'.uniqid();
    $put = function (string $path, int $days, string $content = 'x') use ($root) {
        File::ensureDirectoryExists(dirname("$root/$path"));
        file_put_contents("$root/$path", $content);
        touch("$root/$path", time() - $days * 86400);
    };
    $backups = 'storage/app/private/backups';
    $gone = [
        'storage/logs/laravel-old.log' => 15, 'storage/framework/sessions/old' => 8,
        'storage/app/private/imports/a.xlsx' => 2, 'storage/app/private/livewire-tmp/a.png' => 2,
        "$backups/mybudgetway-site-1.zip" => 2, "$backups/dump-1.sql" => 2, "$backups/mybudgetway-backup-20260101-000000.zip" => 300,
    ];
    $kept = [
        'storage/logs/laravel-new.log' => 13, 'storage/framework/sessions/new' => 6, 'storage/framework/views/a.php' => 90,
        'storage/app/private/imports/now.xlsx' => 0, "$backups/mybudgetway-site-2.zip" => 0,
        "$backups/mybudgetway-backup-20260201-000000.zip" => 270, "$backups/mybudgetway-backup-20260301-000000.zip" => 240, "$backups/mybudgetway-backup-20260401-000000.zip" => 210,
        'storage/app/private/goals/w/photo.jpg' => 400, 'storage/logs/.gitignore' => 400, 'storage/framework/sessions/.gitignore' => 400,
        'vendor/autoload.php' => 400, 'vendor.old/a/b.php' => 0, '.env' => 400,
    ];
    foreach ($gone + $kept as $path => $days) {
        $put($path, $days);
    }
    $put('storage/framework/cache/data/aa/expired', 0, (time() - 10).'s:1:"x";');
    $put('storage/framework/cache/data/aa/valid', 0, (time() + 999).'s:1:"x";');

    $done = (new StorageCleaner($root))->run();

    foreach (array_keys($gone) as $path) {
        expect(file_exists("$root/$path"))->toBeFalse($path);
    }
    // vendor.old was just made: a deployment may be running.
    foreach (array_keys($kept) as $path) {
        expect(file_exists("$root/$path"))->toBeTrue($path);
    }
    expect(file_exists("$root/storage/framework/cache/data/aa/expired"))->toBeFalse()
        ->and(file_exists("$root/storage/framework/cache/data/aa/valid"))->toBeTrue()
        ->and(array_sum($done))->toBe(count($gone) + 1);
    File::deleteDirectory($root);
});

it('runs every night with the existing cron line', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command.' '.$e->expression);
    expect($commands->contains(fn ($c) => str_contains($c, 'mybudgetway:clean') && str_ends_with($c, '30 3 * * *')))->toBeTrue();
});
