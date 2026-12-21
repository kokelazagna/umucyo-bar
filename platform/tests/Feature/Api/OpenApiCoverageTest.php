<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * B12 (P-059): docs/api/openapi.json documents every /api/v1 route, documents
 * no route that does not exist, names the ability each route checks, and every
 * `$ref` in it resolves.
 */
class OpenApiCoverageTest extends TestCase
{
    /** @return array<string, mixed> */
    private function document(): array
    {
        $path = base_path('../docs/api/openapi.json');
        $this->assertFileExists($path);
        $doc = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('3.1.0', $doc['openapi']);

        return $doc;
    }

    /** @return array<string, list<string>> "METHOD /path" => abilities checked by the route */
    private function routes(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            $abilities = array_values(array_map(fn ($m) => Str::after($m, 'can:'),
                array_filter($route->gatherMiddleware(), fn ($m) => str_starts_with($m, 'can:'))));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[$method.' /'.Str::after($route->uri(), 'api/v1/')] = $abilities;
            }
        }
        ksort($routes);

        return $routes;
    }

    public function test_every_route_is_documented_and_every_documented_operation_exists(): void
    {
        $documented = [];
        foreach ($this->document()['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method).' '.$path;
            }
        }
        sort($documented);
        $routes = array_keys($this->routes());

        $this->assertSame([], array_values(array_diff($routes, $documented)), 'Routes missing from docs/api/openapi.json');
        $this->assertSame([], array_values(array_diff($documented, $routes)), 'Documented operations without a route');
        $this->assertCount(148, $documented); // D-143: the logo (2); D-123: auth/register, with confirm and resend (D-130); D-102: GET tables/my-orders; D-105: 5 waiter-area operations; D-108: platform overview and organizations report; D-115: 6 billing operations; D-119: PUT platform/me and me/password; D-120: 9 for the second step, recovery and settings
    }

    public function test_the_documented_ability_and_security_match_each_route(): void
    {
        $doc = $this->document();
        $public = ['GET /health', 'POST /auth/login', 'POST /platform/auth/login', 'POST /auth/register', 'POST /auth/register/confirm', 'POST /auth/register/resend', 'POST /auth/forgot-password', 'POST /auth/reset-password', 'POST /platform/auth/challenge', 'POST /platform/auth/forgot-password', 'POST /platform/auth/reset-password'];
        foreach ($this->routes() as $key => $abilities) {
            [$method, $path] = explode(' ', $key, 2);
            $op = $doc['paths'][$path][strtolower($method)];
            if ($abilities !== []) {
                $this->assertSame(implode(' ', $abilities), $op['x-ability'], $key);
            } else {
                $this->assertStringNotContainsString('.', $op['x-ability'], $key);
            }
            if (in_array($key, $public, true)) {
                $this->assertSame([], $op['security'], $key);
            } else {
                $scheme = str_starts_with($path, '/platform/') ? 'platformSession' : 'memberSession';
                $this->assertSame([[$scheme => []]], $op['security'], $key);
                $this->assertArrayHasKey('401', $op['responses'], $key);
            }
            if ($method !== 'GET') {
                $this->assertArrayHasKey('419', $op['responses'], $key);
            }
            preg_match_all('/\{([a-z]+)\}/', $path, $placeholders);
            $pathParams = array_values(array_map(fn ($p) => $p['name'], array_filter($op['parameters'] ?? [], fn ($p) => $p['in'] === 'path')));
            $this->assertSame($placeholders[1], $pathParams, $key);
            foreach ($op['parameters'] ?? [] as $parameter) {
                $this->assertContains($parameter['in'], ['path', 'query'], $key);
            }
        }
    }

    public function test_every_reference_resolves(): void
    {
        $doc = $this->document();
        $refs = [];
        array_walk_recursive($doc, function ($value, $key) use (&$refs): void {
            if ($key === '$ref') {
                $refs[] = $value;
            }
        });
        $this->assertNotEmpty($refs);
        foreach (array_unique($refs) as $ref) {
            $node = $doc;
            foreach (explode('/', Str::after($ref, '#/')) as $part) {
                $this->assertIsArray($node, $ref);
                $this->assertArrayHasKey($part, $node, $ref);
                $node = $node[$part];
            }
        }
    }
}
