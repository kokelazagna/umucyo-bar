<?php

namespace Tests\Feature\Sync;

use App\Models\Expense;
use App\Support\Catalog\LegacyCodes;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Performance P5: bars sending their offline expenses at the same moment. A code another bar took a moment
 * before must not refuse the expense (the deadlock retry is proven in SyncConcurrencyTest, on demand).
 */
class PerformanceP5Test extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    public function test_a_taken_expense_code_goes_on_with_the_next_one(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $other = $this->member('owner')[0]->organization; // another bar that took the codes first
        $mine = DB::table('expense_categories')->insertGetId(['organization_id' => $org->id, 'name' => 'P5 '.$this->token(), 'status' => 'active']);
        $theirs = DB::table('expense_categories')->insertGetId(['organization_id' => $other->id, 'name' => 'P5 '.$this->token(), 'status' => 'active']);
        TenantContext::current()->set($org->id);
        $row = ['description' => 'P5', 'amount' => '500.00', 'payment_method' => 'mobile_money', 'expense_date' => '2026-12-22', 'recorded_by' => $owner->id];
        $tried = [];
        $expense = LegacyCodes::issueExpense(function (string $code) use (&$tried, $other, $theirs, $mine, $row): Expense {
            $tried[] = $code;
            if (count($tried) <= 5) { // more often than the three attempts of before
                DB::table('expenses')->insert(['organization_id' => $other->id, 'expense_code' => $code, 'expense_category_id' => $theirs] + $row);
            }

            return Expense::create(['expense_code' => $code, 'expense_category_id' => $mine] + $row);
        });
        $first = (int) substr($tried[0], 4);
        $this->assertSame(range($first, $first + 5), array_map(fn (string $c) => (int) substr($c, 4), $tried), 'no code is skipped');
        $this->assertSame($tried[5], $expense->expense_code);
        $this->assertSame($org->id, (int) $expense->organization_id);
        $this->assertSame(1, DB::table('expenses')->where('organization_id', $org->id)->count());
    }

    public function test_another_unique_error_is_not_hidden(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        TenantContext::current()->set($org->id);
        $this->expectException(UniqueConstraintViolationException::class);
        $sync = ['client_id' => 'p5-same-key-'.$this->token(), 'user_id' => $owner->id, 'action_type' => 'pos_sale', 'payload' => '{}', 'status' => 'accepted', 'organization_id' => $org->id];
        LegacyCodes::issueExpense(function () use ($sync): Expense {
            DB::table('sync_log')->insert($sync);
            DB::table('sync_log')->insert($sync); // another key than expense_code: must not be taken for a taken code

            return new Expense;
        });
    }
}
