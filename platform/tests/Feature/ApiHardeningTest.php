<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use RuntimeException;
use Tests\TestCase;

/**
 * B1.1: API error handling, unauthorized access, security headers, throttling,
 * Sanctum/session configuration and the database session settings.
 */
class ApiHardeningTest extends TestCase
{
    public function test_api_errors_are_json_even_for_a_browser_accept_header(): void
    {
        $this->get('/api/v1/does-not-exist', ['Accept' => 'text/html'])
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');

        $this->post('/api/v1/health', [], ['Accept' => 'text/html'])
            ->assertStatus(405)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_server_errors_reveal_no_internals_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        Route::middleware('api')->prefix('api/v1')->get('/_test/boom', fn () => throw new RuntimeException('secret detail'));

        $response = $this->get('/api/v1/_test/boom');

        $response->assertStatus(500)->assertExactJson(['message' => 'Server Error']);
        $this->assertStringNotContainsString('secret detail', $response->getContent());
    }

    public function test_protected_api_routes_answer_401_json_without_a_session(): void
    {
        Route::middleware(['api', 'auth:sanctum'])->prefix('api/v1')->get('/_test/protected', fn () => 'secret');

        $this->get('/api/v1/_test/protected', ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_security_headers_are_set(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', SecurityHeaders::CSP)
            ->assertHeaderMissing('X-Powered-By')
            ->assertHeaderMissing('Strict-Transport-Security'); // only on HTTPS in production
    }

    public function test_api_is_rate_limited_to_60_requests_per_minute(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->getJson('/api/v1/health')->assertOk();
        }

        $this->getJson('/api/v1/health')->assertStatus(429);
    }

    public function test_health_reports_a_database_outage_as_503_without_details(): void
    {
        config(['database.connections.mariadb.port' => 1]);
        DB::purge('mariadb');

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertExactJson(['status' => 'degraded', 'database' => false]);
    }

    public function test_sanctum_stateful_api_and_session_cookie_settings(): void
    {
        $api = app('router')->getMiddlewareGroups()['api'];

        $this->assertContains(EnsureFrontendRequestsAreStateful::class, $api);
        $this->assertSame(['web'], config('sanctum.guard'));
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertSame(30, (int) config('session.lifetime'));
        $this->assertFalse(config('cors.supports_credentials'));
    }

    public function test_database_session_matches_the_server_sql_mode_and_kigali_time(): void
    {
        $this->assertSame(
            DB::scalar('SELECT @@GLOBAL.sql_mode'),
            DB::scalar('SELECT @@SESSION.sql_mode'),
            'Laravel must use the same sql_mode as the server and the legacy app (D-014).'
        );
        $this->assertStringNotContainsString('STRICT', (string) DB::scalar('SELECT @@SESSION.sql_mode'));
        $this->assertSame('+02:00', DB::scalar('SELECT @@SESSION.time_zone'));

        $dbNow = new \DateTimeImmutable((string) DB::scalar('SELECT NOW()'), new \DateTimeZone('Africa/Kigali'));
        $this->assertLessThan(60, abs($dbNow->getTimestamp() - time()));
    }

    public function test_web_pages_are_only_the_signed_in_shell_and_no_scaffolding(): void
    {
        // F1 (D-063): "/" is the signed-in home; guests are sent to sign-in. No Laravel scaffolding pages.
        $this->get('/')->assertRedirect('/login?return=%2F');
        $this->assertFileDoesNotExist(resource_path('views/welcome.blade.php'));

        $package = json_decode((string) file_get_contents(base_path('package.json')), true);
        $this->assertArrayNotHasKey('tailwindcss', $package['devDependencies']);
        $this->assertArrayNotHasKey('@tailwindcss/vite', $package['devDependencies']);
    }
}
