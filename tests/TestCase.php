<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tests refresh the database: they must never run against the app's own
     * database. A cached config (php artisan config:cache) would ignore
     * phpunit.xml, so the run stops before anything is touched.
     */
    public function createApplication()
    {
        if (is_file(dirname(__DIR__).'/bootstrap/cache/config.php')) {
            fwrite(STDERR, "\nTests aborted: bootstrap/cache/config.php exists and would override phpunit.xml. Run: php artisan config:clear\n");
            exit(1);
        }

        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");
        // mybudgetway_test, or the parallel copies mybudgetway_test_test_1, _2…
        if (! preg_match('/_test(_test)?(_\d+)?$/', $database) && $database !== ':memory:') {
            fwrite(STDERR, "\nTests aborted: the database \"{$database}\" is not a test database (its name must end in _test).\n");
            exit(1);
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Second check on the live connection (what the tests really talk to).
        $name = (string) DB::connection()->getDatabaseName();
        if (! preg_match('/_test(_test)?(_\d+)?$/', $name) && $name !== ':memory:') {
            fwrite(STDERR, "\nTests aborted: connected to \"{$name}\", which is not a test database.\n");
            exit(1);
        }

        $this->withoutVite();
    }
}
