<?php

namespace Tests\Feature;

use App\Console\Commands\AdoptBaseline;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * B1 foundation: platform, configuration, baseline adoption and safety guards.
 * Read-only: no test writes to the database.
 */
class FoundationTest extends TestCase
{
    public function test_runs_on_the_isolated_mariadb_10_11_test_database(): void
    {
        $this->assertSame('umucyo_laravel_test', DB::scalar('SELECT DATABASE()'));
        $this->assertStringContainsString('10.11', (string) DB::scalar('SELECT VERSION()'));
        $this->assertSame(3307, (int) DB::scalar('SELECT @@port'));
    }

    public function test_platform_versions_and_locale_settings(): void
    {
        $this->assertSame(13, (int) explode('.', app()->version())[0]);
        $this->assertTrue(version_compare(PHP_VERSION, '8.4.0', '>='));
        $this->assertSame('Africa/Kigali', config('app.timezone'));
        $this->assertSame('Africa/Kigali', date_default_timezone_get());
    }

    public function test_baseline_adopts_the_full_legacy_schema(): void
    {
        $db = DB::getDatabaseName();
        $tables = (int) DB::scalar(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> 'migrations'",
            [$db]
        );
        $fks = (int) DB::scalar('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ?', [$db]);
        $orgFks = (int) DB::scalar(
            "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'organization_id' AND REFERENCED_TABLE_NAME = 'organizations'",
            [$db]
        );
        $nullable = DB::select(
            "SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'organization_id' AND IS_NULLABLE = 'YES'",
            [$db]
        );

        $this->assertSame(31, $tables);
        $this->assertSame(76, $fks);
        $this->assertSame(22, $orgFks);
        $this->assertSame(['audit_logs'], array_map(fn ($r) => $r->t, $nullable));
        $this->assertSame(
            [AdoptBaseline::BASELINE],
            DB::table('migrations')->pluck('migration')->all()
        );
    }

    public function test_health_endpoint_is_versioned_and_reveals_no_internals(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()->assertExactJson(['status' => 'ok', 'database' => true]);
        $this->getJson('/api/health')->assertNotFound();
    }

    public function test_sanctum_session_cookie_endpoint_exists(): void
    {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
    }

    public function test_no_storage_file_serving_routes(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();

        $this->assertEmpty(array_filter($uris, fn (string $u) => str_starts_with($u, 'storage/')));
        $this->assertNotContains('api/v1/user', $uris);
    }

    public function test_destructive_database_commands_are_prohibited(): void
    {
        foreach (['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe'] as $command) {
            $this->artisan($command, ['--force' => true])->assertFailed();
        }
        $this->assertSame(32, (int) DB::scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [DB::getDatabaseName()]
        ));
    }

    public function test_schema_dump_contains_no_drop_statements(): void
    {
        $dump = (string) file_get_contents(database_path('schema/mariadb-schema.sql'));

        $this->assertDoesNotMatchRegularExpression('/^DROP /mi', $dump);
        $this->assertSame(32, substr_count($dump, 'CREATE TABLE'));
        $this->assertStringContainsString(AdoptBaseline::BASELINE, $dump);
    }

    public function test_baseline_cannot_be_rolled_back(): void
    {
        $migration = require database_path('migrations/'.AdoptBaseline::BASELINE.'.php');

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    /**
     * platform/.htaccess must keep the Laravel tree out of the legacy site.
     * Needs the legacy Apache (port 80); skipped when it is not running.
     */
    public function test_platform_is_not_reachable_through_the_legacy_site(): void
    {
        $base = 'http://localhost/umucyo-bar';
        try {
            Http::timeout(3)->get($base.'/route.php?url=auth/login')->throw();
        } catch (\Throwable) {
            $this->markTestSkipped('The legacy Apache site is not reachable.');
        }

        foreach (['platform/', 'platform/.env', 'platform/.env.example', 'platform/composer.json', 'platform/vendor/autoload.php', 'platform/public/index.php', 'platform/database/schema/mariadb-schema.sql', 'platform/storage/logs/laravel.log'] as $path) {
            $this->assertSame(403, Http::timeout(3)->get($base.'/'.$path)->status(), $path);
        }
    }
}
