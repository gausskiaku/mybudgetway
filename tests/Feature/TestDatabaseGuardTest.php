<?php

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
| The test suite never touches the app database (mybudgetway): phpunit.xml
| forces the test database and tests/TestCase.php stops the run otherwise,
| before RefreshDatabase migrates anything.
*/

it('runs against the test database only', function () {
    expect(DB::connection()->getDatabaseName())->toStartWith('mybudgetway_test')
        ->and(TestCase::isTestDatabase('mybudgetway'))->toBeFalse()
        ->and(TestCase::isTestDatabase('mybudgetway_prod'))->toBeFalse()
        ->and(TestCase::isTestDatabase('mybudgetway_test'))->toBeTrue()
        ->and(TestCase::isTestDatabase('mybudgetway_test_test_3'))->toBeTrue();
});

it('forces the test database in phpunit.xml, whatever .env says', function () {
    $xml = file_get_contents(base_path('phpunit.xml'));
    expect($xml)->toContain('<env name="DB_DATABASE" value="mybudgetway_test" force="true"/>')
        ->toContain('<env name="APP_ENV" value="testing" force="true"/>')
        ->and(file_exists(base_path('.env.testing')))->toBeFalse()
        ->and(file_exists(base_path('bootstrap/cache/config.php')))->toBeFalse();
    // The guard runs in createApplication(), i.e. before RefreshDatabase migrates.
    $src = file_get_contents(base_path('tests/TestCase.php'));
    expect(strpos($src, 'isTestDatabase($database)'))->toBeLessThan(strpos($src, 'protected function setUp'));
});
