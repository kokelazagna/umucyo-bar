<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every Laravel test refuses to run unless the connection points at a
     * *_test database (CLAUDE.md §14). Checked against the live connection,
     * not only the configuration.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Laravel does not fire CommandStarting/CommandFinished while PHPUnit
        // runs, which would switch off the command guard (AppServiceProvider)
        // for $this->artisan() calls. Turn the events on so the same guard that
        // protects the CLI also protects every test.
        $this->app->make(Kernel::class)->rerouteSymfonyCommandEvents();

        $database = (string) DB::connection()->getDatabaseName();
        $actual = (string) DB::scalar('SELECT DATABASE()');

        if (! str_ends_with($database, '_test') || $actual !== $database) {
            throw new RuntimeException("Refused: tests must run on a *_test database, not '{$actual}'.");
        }
    }
}
