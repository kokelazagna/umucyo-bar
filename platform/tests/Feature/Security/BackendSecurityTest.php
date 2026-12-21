<?php

namespace Tests\Feature\Security;

use App\Support\Auth\Abilities;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * B12 security review (P-060, P-061): the route inventory (every route behind
 * the right guard and an ability, or on the reasoned list below), CSRF on every
 * state-changing route, the dedicated sync rate limit (S9) and no secrets in
 * the answers. The model inventory (scope, $fillable) is B2's SchemaMappingTest.
 */
class BackendSecurityTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    /** Tenant routes without a `can:` middleware, with the reason (checked in the code). */
    private const OPEN_TO_EVERY_MEMBER = [
        'GET api/v1/areas' => 'B8: the floor is read by every role (legacy table_controller.php)',
        'GET api/v1/tables' => 'B8: as areas',
        'GET api/v1/reports' => 'B9: lists only the reports the role may open; 403 without any report ability',
        'GET api/v1/reports/{slug}' => 'B9: ReportController::authorizeReport per report',
        'GET api/v1/reports/{slug}/export' => 'B9: as the report',
        'GET api/v1/sync/data' => 'B10: snapshot blocks per role (P-048)',
        'POST api/v1/sync/push' => 'B10: role checked per item (Y1, P-049)',
        'GET api/v1/auth/me' => 'B3: own session',
        'GET api/v1/auth/profile' => 'B13 G2: own account',
        'PUT api/v1/auth/profile' => 'B13 G2: own account',
        'PUT api/v1/auth/password' => 'B13 G2: own account (current password required)',
        'GET api/v1/auth/preferences' => 'B13 G8: own account',
        'PUT api/v1/auth/preferences' => 'B13 G8: own account',
    ];

    /** Routes without a session (login, password recovery and health). */
    private const PUBLIC = ['GET api/v1/health', 'POST api/v1/auth/login', 'POST api/v1/platform/auth/login',
        'POST api/v1/auth/register', 'POST api/v1/auth/register/confirm', 'POST api/v1/auth/register/resend', 'POST api/v1/auth/forgot-password', 'POST api/v1/auth/reset-password', 'POST api/v1/platform/auth/challenge', 'POST api/v1/platform/auth/forgot-password', 'POST api/v1/platform/auth/reset-password'];

    /** @return array<string, RouteItem> "METHOD uri" => route, for every /api/v1 route */
    private function apiRoutes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[$method.' '.$route->uri()] = $route;
            }
        }
        ksort($routes);

        return $routes;
    }

    public function test_every_route_sits_behind_its_guard_and_an_ability(): void
    {
        $routes = $this->apiRoutes();
        $this->assertCount(148, $routes, // D-143: the logo (2); D-123: auth/register, with confirm and resend (D-130); D-102: GET tables/my-orders; D-105: tables/orders, waiter-assignments (3), table-sessions waiter; D-108: platform overview, reports/organizations; D-115: invoices (5), invoice-payments void; D-119: PUT platform/me, me/password; D-120: platform auth (3), me/authenticator (4), settings (2)
            'A route was added or removed: update this inventory and docs/api/openapi.json.');

        $unexplained = [];
        foreach ($routes as $key => $route) {
            $mw = $route->gatherMiddleware();
            $platform = str_starts_with($route->uri(), 'api/v1/platform/');
            if (in_array($key, self::PUBLIC, true) || $key === 'POST api/v1/auth/logout' || $key === 'POST api/v1/platform/auth/logout') {
                continue;
            }
            if ($platform) {
                $this->assertContains('auth:platform', $mw, $key);
                $this->assertContains('platform.active', $mw, $key);
                if (! in_array($key, ['GET api/v1/platform/me'], true)) {
                    $this->assertContains('throttle:platform', $mw, $key);
                }

                continue;
            }
            $this->assertContains('auth:sanctum', $mw, $key);
            if ($key !== 'POST api/v1/auth/organization') {
                $this->assertContains('tenant', $mw, $key);
            }
            $abilities = array_filter($mw, fn ($m) => str_starts_with($m, 'can:'));
            if ($abilities === [] && ! isset(self::OPEN_TO_EVERY_MEMBER[$key]) && $key !== 'POST api/v1/auth/organization') {
                $unexplained[] = $key;
            }
            foreach ($abilities as $ability) {
                $this->assertArrayHasKey(Str::after($ability, 'can:'), Abilities::MAP, $key);
            }
        }
        $this->assertSame([], $unexplained, 'Tenant routes without an ability and without a reason.');
    }

    public function test_every_state_changing_route_needs_the_csrf_token(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $checked = 0;
        foreach ($this->apiRoutes() as $key => $route) {
            [$method] = explode(' ', $key, 2);
            if ($method === 'GET') {
                continue;
            }
            Cache::flush();
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            $this->spa()->json($method, $uri, [])->assertStatus(419);
            $checked++;
        }
        $this->assertGreaterThanOrEqual(50, $checked);
    }

    public function test_sync_has_its_own_limit_of_300_per_minute_and_leaves_the_api_limit_alone(): void
    {
        $this->actingMember('cashier');
        Cache::flush();

        for ($i = 1; $i <= 300; $i++) {
            $this->postJson('/api/v1/sync/push', ['_csrf' => 'x', 'actions' => []])->assertStatus(422);
        }
        $this->postJson('/api/v1/sync/push', ['_csrf' => 'x', 'actions' => []])->assertStatus(429);
        $this->getJson('/api/v1/sync/data')->assertStatus(429);

        // The 60/min API bucket was not used by the sync requests.
        for ($i = 1; $i <= 59; $i++) {
            $this->getJson('/api/v1/areas')->assertOk();
        }
    }

    public function test_no_answer_carries_a_password_hash_or_token(): void
    {
        [$owner] = $this->actingMember('owner');
        $this->spa();

        foreach (['/api/v1/auth/me', '/api/v1/users', '/api/v1/users/'.$owner->id, '/api/v1/organization', '/api/v1/sync/data', '/api/v1/audit-logs'] as $uri) {
            Cache::flush();
            $body = $this->nextRequest()->getJson($uri)->assertOk()->getContent();
            foreach (['password_hash', 'remember_token', '"password"', '$2y$'] as $secret) {
                $this->assertStringNotContainsString($secret, $body, $uri);
            }
        }
    }
}
