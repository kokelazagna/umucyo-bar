<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * The guard checks the database a connection REALLY reaches. These tests never
 * touch the live database: they mark the harmless empty `test` schema as
 * forbidden, or point a probe connection at it, and expect a refusal.
 */
class DatabaseGuardTest extends TestCase
{
    private array $originalForbidden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalForbidden = AppServiceProvider::$forbiddenDatabases;
        if (! DB::scalar("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'test'")) {
            $this->markTestSkipped("The empty probe schema 'test' does not exist on this server.");
        }
    }

    protected function tearDown(): void
    {
        AppServiceProvider::$forbiddenDatabases = $this->originalForbidden;
        DB::purge('probe');
        parent::tearDown();
    }

    /** A probe connection that copies the test connection with overrides. */
    private function probe(array $overrides): void
    {
        config(['database.connections.probe' => array_merge(config('database.connections.mariadb'), $overrides)]);
        DB::purge('probe');
    }

    private function urlTo(string $database): string
    {
        $c = config('database.connections.mariadb');

        return sprintf('mariadb://%s:%s@%s:%s/%s', rawurlencode($c['username']), rawurlencode((string) $c['password']), $c['host'], $c['port'], $database);
    }

    public function test_a_forbidden_database_is_refused_after_a_runtime_switch(): void
    {
        AppServiceProvider::$forbiddenDatabases[] = 'test';
        $this->probe(['database' => 'test']);

        try {
            DB::connection('probe')->scalar('SELECT 1');
            $this->fail('The connection to a forbidden database was not refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("Refused: Laravel is not approved to use the database 'test'", $e->getMessage());
        }
        $this->assertArrayNotHasKey('probe', DB::getConnections(), 'The refused connection must not stay cached.');
    }

    public function test_a_forbidden_database_reached_through_db_url_is_refused(): void
    {
        AppServiceProvider::$forbiddenDatabases[] = 'test';
        // The configured name says a test database; the URL really reaches `test`.
        $this->probe(['database' => 'umucyo_laravel_test', 'url' => $this->urlTo('test')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("'test'");
        DB::connection('probe')->scalar('SELECT 1');
    }

    public function test_migrate_is_refused_when_the_configured_name_is_not_a_copy(): void
    {
        $this->probe(['database' => 'some_other_db']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("may only run on umucyo_dev or a *_test database, not 'some_other_db'");
        $this->artisan('migrate', ['--database' => 'probe', '--force' => true]);
    }

    public function test_migrate_is_refused_when_the_url_reaches_a_non_copy(): void
    {
        // Allowed name in the config, but the URL reaches `test` (not a copy).
        $this->probe(['database' => 'umucyo_dev', 'url' => $this->urlTo('test')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("would reach 'test'");
        $this->artisan('migrate', ['--database' => 'probe', '--force' => true]);
    }

    public function test_migrate_is_refused_on_a_populated_copy_without_the_baseline(): void
    {
        $copy = 'umucyo_live1011_test';
        if (! DB::scalar('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$copy])) {
            $this->markTestSkipped("The legacy test copy {$copy} does not exist on this server.");
        }
        if (DB::scalar('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$copy, 'migrations'])) {
            $this->markTestSkipped("{$copy} already has a Laravel `migrations` table, so it is not an unadopted copy.");
        }
        $this->probe(['database' => $copy]);
        $before = (int) DB::scalar('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$copy]);

        try {
            $this->artisan('migrate', ['--database' => 'probe', '--force' => true]);
            $this->fail('migrate was not refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('the baseline is not recorded', $e->getMessage());
        }
        $this->assertSame($before, (int) DB::scalar('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$copy]));
    }

    /** F8 (D-141): the database named in DB_SERVER_DATABASE passes the name check for migrate only when named. */
    public function test_the_named_server_database_may_be_migrated_and_no_other(): void
    {
        // The configured name is the server's; the URL reaches this test copy, so migrate has nothing to do.
        $this->probe(['database' => 'umucyo_srvprobe', 'url' => $this->urlTo('umucyo_laravel_test')]);

        try {
            $this->artisan('migrate', ['--database' => 'probe', '--force' => true]);
            $this->fail('migrate was not refused without DB_SERVER_DATABASE.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("not 'umucyo_srvprobe'", $e->getMessage());
        }

        config(['database.server_database' => 'umucyo_srvprobe']);
        $this->artisan('migrate', ['--database' => 'probe', '--force' => true])->assertExitCode(0);

        config(['database.server_database' => 'umucyo_other']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("not 'umucyo_srvprobe'");
        $this->artisan('migrate', ['--database' => 'probe', '--force' => true]);
    }

    /** Seeders and rollback stay on the copies, even on the named server database. */
    public function test_seeders_and_rollback_are_refused_on_the_server_database(): void
    {
        config(['database.server_database' => 'umucyo_srvprobe']);
        $this->probe(['database' => 'umucyo_srvprobe', 'url' => $this->urlTo('umucyo_laravel_test')]);
        foreach (['db:seed', 'migrate:rollback'] as $command) {
            try {
                $this->artisan($command, ['--database' => 'probe', '--force' => true]);
                $this->fail("{$command} was not refused.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("not 'umucyo_srvprobe'", $e->getMessage());
            }
        }
    }

    public function test_the_test_connection_itself_is_allowed(): void
    {
        $this->assertSame('umucyo_laravel_test', AppServiceProvider::actualDatabase('mariadb'));
    }
}
