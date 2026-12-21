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

    /** Laravel-owned tables added by approved migrations after the baseline (P-018). */
    private const LARAVEL_TABLES = ['migrations', 'organization_user', 'platform_admins',
        'password_reset_tokens', 'user_preferences', 'plans', 'organization_subscriptions', // B13 (D-056)
        'waiter_assignments', // D-105
        'platform_invoices', 'platform_invoice_lines', 'platform_invoice_payments', // D-115
        'platform_admin_authenticators', 'platform_admin_backup_codes', 'platform_password_resets', 'platform_settings', // D-120
        'terms_acceptances', // D-129
        'organization_profiles']; // D-143

    /** Laravel-owned tables created after the baseline schema dump was last written (B13). */
    private const AFTER_DUMP = ['waiter_assignments', 'platform_invoices', 'platform_invoice_lines', 'platform_invoice_payments',
        'platform_admin_authenticators', 'platform_admin_backup_codes', 'platform_password_resets', 'platform_settings', 'terms_acceptances', 'organization_profiles'];

    public function test_baseline_adopts_the_full_legacy_schema(): void
    {
        $db = DB::getDatabaseName();
        $own = "'".implode("','", self::LARAVEL_TABLES)."'";
        $tables = (int) DB::scalar(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME NOT IN ({$own})",
            [$db]
        );
        $fks = (int) DB::scalar("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME NOT IN ({$own})", [$db]);
        $b3Fks = (int) DB::scalar("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME IN ({$own})", [$db]);
        $orgFks = (int) DB::scalar(
            "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'organization_id' AND REFERENCED_TABLE_NAME = 'organizations' AND TABLE_NAME NOT IN ({$own})",
            [$db]
        );
        $nullable = DB::select(
            "SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'organization_id' AND IS_NULLABLE = 'YES'",
            [$db]
        );

        $this->assertSame(31, $tables);
        $this->assertSame(76, $fks);
        $this->assertSame(29, $b3Fks, 'organization_user (4) + platform_admins (1) + user_preferences (1) + organization_subscriptions (3) + waiter_assignments (5, D-105) + platform_invoices (4), platform_invoice_lines (1), platform_invoice_payments (3) (D-115) + one on each of the four D-120 tables + terms_acceptances (2, D-129) + organization_profiles (1, D-143).');
        $this->assertSame(22, $orgFks);
        $this->assertSame(['audit_logs'], array_map(fn ($r) => $r->t, $nullable));
        $this->assertSame(
            [AdoptBaseline::BASELINE, '2026_12_04_000001_create_organization_user_table', '2026_12_04_000002_create_platform_admins_table',
                '2026_12_07_000001_add_card_payment_method', '2026_12_07_000002_create_password_reset_tokens_table',
                '2026_12_07_000003_create_user_preferences_table', '2026_12_07_000004_create_plans_and_subscriptions_tables',
                '2026_12_13_000001_add_waiter_role', // D-102: one row in roles, no schema change
                '2026_12_14_000001_create_waiter_assignments_table', // D-105
                '2026_12_14_000002_create_platform_billing_tables', // D-115
                '2026_12_15_000001_create_platform_security_tables', // D-120
                '2026_12_15_000002_names_belong_to_each_organization', // D-126
                '2026_12_15_000003_create_terms_acceptances_table', // D-129
                '2026_12_21_000001_create_organization_profiles_table'], // D-143
            DB::table('migrations')->orderBy('id')->pluck('migration')->all()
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
        $this->assertSame(31 + count(self::LARAVEL_TABLES), (int) DB::scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
            [DB::getDatabaseName()]
        ));
    }

    public function test_schema_dump_contains_no_drop_statements(): void
    {
        $dump = (string) file_get_contents(database_path('schema/mariadb-schema.sql'));

        $this->assertDoesNotMatchRegularExpression('/^DROP /mi', $dump);
        $this->assertSame(31 + count(self::LARAVEL_TABLES) - count(self::AFTER_DUMP), substr_count($dump, 'CREATE TABLE'));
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
