<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class AdminRolesTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    /** @return list<array{0: string, 1: string, 2: array}> method, path, body ({id} = a member of the organization) */
    private function endpoints(): array
    {
        return [
            ['GET', '/api/v1/roles', []],
            ['GET', '/api/v1/users', []],
            ['GET', '/api/v1/users/{id}', []],
            ['POST', '/api/v1/users', $this->userBody()],
            ['PUT', '/api/v1/users/{id}', ['full_name' => 'Changed Name']],
            ['POST', '/api/v1/users/{id}/toggle', []],
            ['GET', '/api/v1/audit-logs', []],
            ['GET', '/api/v1/audit-logs/actions', []],
            ['GET', '/api/v1/organization', []],
            ['PUT', '/api/v1/organization', ['name' => 'Renamed by someone']],
            ['GET', '/api/v1/organization/export', []],
        ];
    }

    public function test_only_the_owner_reaches_the_administration(): void
    {
        foreach (['manager', 'cashier', 'stock_manager'] as $role) {
            [$user, $org] = $this->actingMember($role);
            [$target] = $this->member('cashier', $org);
            $before = [DB::table('users')->count(), DB::table('audit_logs')->where('organization_id', $org->id)->whereNotIn('action', ['login'])->count(),
                DB::table('organizations')->where('id', $org->id)->value('name'), DB::table('users')->where('id', $target->id)->value('status')];
            foreach ($this->endpoints() as [$method, $path, $body]) {
                $this->api()->json($method, str_replace('{id}', (string) $target->id, $path), $body)->assertForbidden();
            }
            $after = [DB::table('users')->count(), DB::table('audit_logs')->where('organization_id', $org->id)->whereNotIn('action', ['login'])->count(),
                DB::table('organizations')->where('id', $org->id)->value('name'), DB::table('users')->where('id', $target->id)->value('status')];
            $this->assertSame($before, $after, "{$role}: a refused request changes nothing");
            $this->assertNotNull($user);
        }

        [, $org] = $this->actingMember('owner');
        [$target] = $this->member('cashier', $org);
        foreach ($this->endpoints() as [$method, $path, $body]) {
            if ($path === '/api/v1/users/{id}' && $method === 'PUT') {
                $body = ['full_name' => $target->full_name, 'username' => $target->username, 'email' => (string) $target->email, 'phone' => '',
                    'role_id' => $this->role('cashier')->id, 'status' => 'active'];
            }
            $response = $this->api()->json($method, str_replace('{id}', (string) $target->id, $path), $body);
            $status = $response->baseResponse->getStatusCode();
            if ($response->baseResponse instanceof BinaryFileResponse) {
                ob_start();
                $response->baseResponse->sendContent(); // sends and deletes the temporary export file
                ob_end_clean();
            }
            $this->assertContains($status, [200, 201], "owner {$method} {$path}");
        }
    }

    public function test_guests_suspended_members_and_csrf(): void
    {
        foreach ($this->endpoints() as [$method, $path, $body]) {
            Cache::flush();
            $this->nextRequest()->spa()->json($method, str_replace('{id}', '1', $path), $body)->assertUnauthorized();
        }

        [$owner, $org] = $this->actingMember('owner');
        DB::table('organization_user')->where('user_id', $owner->id)->update(['status' => 'suspended']);
        $this->api()->getJson('/api/v1/users')->assertForbidden();
        DB::table('organizations')->where('id', $org->id)->update(['status' => 'suspended']);
        $this->actingMember('owner'); // a suspension ends the session: a new owner for the CSRF checks

        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->api()->postJson('/api/v1/users', $this->userBody())->assertStatus(419);
        $this->api()->putJson('/api/v1/organization', ['name' => 'No token'])->assertStatus(419);
        $this->api()->getJson('/api/v1/users')->assertOk(); // reads need no token
    }
}
