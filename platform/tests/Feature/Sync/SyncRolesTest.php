<?php

namespace Tests\Feature\Sync;

use App\Actions\Sync\ProcessSyncItem;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B10 roles (P-048, P-049 Y1): each queued type needs its online ability
 * (pos_sale and table actions: manager, cashier; expense_create: manager;
 * owner always); a refusal is a `rejected` item, not an HTTP 403. The
 * snapshot blocks follow the role. Guests 401, suspended members 403, and
 * the CSRF check (419) with the legacy `_csrf` body field (X5).
 */
class SyncRolesTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    private const TYPES = ['pos_sale', 'table_draft_add', 'table_draft_update', 'table_serve', 'table_settle', 'expense_create'];

    public function test_every_role_on_every_type(): void
    {
        [$manager] = $this->actingMember('manager');
        $allowed = [
            'owner' => self::TYPES,
            'manager' => self::TYPES,
            'cashier' => ['pos_sale', 'table_draft_add', 'table_draft_update', 'table_serve', 'table_settle'],
            'waiter' => ['table_draft_add', 'table_draft_update', 'table_serve'], // D-102: no payments, no POS
            'stock_manager' => [],
        ];
        foreach ($allowed as $role => $types) {
            $user = $this->colleague($role, $manager);
            foreach (self::TYPES as $type) {
                $key = $this->key();
                $result = $this->pushResult($type, ['session_id' => 0, 'payment_method' => 'bank'], $key);
                $this->assertSame('rejected', $result['status'], "{$role} {$type}");
                if (in_array($type, $types, true)) {
                    $this->assertNotSame(ProcessSyncItem::NO_PERMISSION, $result['message'], "{$role} {$type} reaches the business rules");
                } else {
                    $this->assertSame(ProcessSyncItem::NO_PERMISSION, $result['message'], "{$role} {$type}");
                }
                $row = DB::table('sync_log')->where('client_id', $key)->first();
                $this->assertSame([$user->id, $type, 'rejected'], [(int) $row?->user_id, $row?->action_type, $row?->status], "{$role} {$type} recorded");
            }
        }
    }

    public function test_snapshot_blocks_follow_the_role(): void
    {
        [$manager] = $this->actingMember('manager');
        $this->stockedProduct(10, '800');
        $this->newCustomer('1000');
        $this->openSession('0');
        DB::table('expense_categories')->insert(['organization_id' => (int) $manager->organization_id, 'name' => 'Water '.$this->token(), 'status' => 'active']);

        $expected = [
            //                customers cash  expense categories
            'owner' => [true, true, true],
            'manager' => [true, true, true],
            'cashier' => [true, true, false],
            'waiter' => [false, false, false],
            'stock_manager' => [false, false, false],
        ];
        foreach ($expected as $role => [$customers, $cash, $expenses]) {
            $this->colleague($role, $manager);
            $snapshot = $this->snapshot();
            $this->assertSame($role, $snapshot['user']['role']);
            $s = $snapshot['snapshot'];
            $this->assertSame(['products', 'categories', 'customers', 'expense_categories', 'cash_session', 'server_time'], array_keys($s), $role);
            $this->assertNotEmpty($s['products'], "{$role} products");
            $this->assertNotEmpty($s['categories'], "{$role} categories");
            $this->assertSame($customers, $s['customers'] !== [], "{$role} customers");
            $this->assertSame($cash, $s['cash_session'] !== null, "{$role} cash session");
            $this->assertSame($expenses, $s['expense_categories'] !== [], "{$role} expense categories");
        }
    }

    public function test_guests_suspended_members_and_csrf(): void
    {
        $this->nextRequest()->spa()->getJson('/api/v1/sync/data')->assertUnauthorized();
        $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['actions' => [['client_id' => $this->key(), 'type' => 'pos_sale']]])->assertUnauthorized();

        [$user] = $this->actingMember('cashier');
        DB::table('organization_user')->where('user_id', $user->id)->update(['status' => 'suspended']);
        $this->nextRequest()->spa()->getJson('/api/v1/sync/data')->assertForbidden();
        $this->push('pos_sale', [])->assertForbidden();
        $this->assertSame(0, DB::table('sync_log')->where('user_id', $user->id)->count());
        $this->actingMember('cashier'); // a suspension ends the session: a new member for the CSRF checks

        // the real CSRF check (Laravel skips it while unit tests run)
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        Cache::flush();
        $csrf = $this->nextRequest()->spa()->getJson('/api/v1/sync/data')->assertOk()->json('csrf');
        $body = fn (?string $token) => array_filter(['_csrf' => $token, 'actions' => [['client_id' => $this->key(), 'type' => 'stock_adjust', 'payload' => []]]]);

        $this->nextRequest()->spa()->postJson('/api/v1/sync/push', $body(null))->assertStatus(419);
        $this->nextRequest()->spa()->postJson('/api/v1/sync/push', $body('wrong-token'))->assertStatus(419);
        $this->nextRequest()->spa()->postJson('/api/v1/sync/push', $body($csrf))->assertOk()
            ->assertJsonPath('results.0.message', ProcessSyncItem::BAD_TYPE);
        $this->nextRequest()->spa()->withHeader('X-CSRF-TOKEN', $csrf)->postJson('/api/v1/sync/push', $body(null))->assertOk();
    }
}
