<?php

namespace Tests\Feature\Models;

use App\Exceptions\ImmutableRecordException;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LedgerGuardTest extends TestCase
{
    use DatabaseTransactions, TenantFixtures;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        [$org, $this->user] = $this->organizationWithUser();
        $this->product = $this->productFor($org, 'LG-1');
        $this->tenant()->set($org->id);
    }

    private function movement(): StockMovement
    {
        return StockMovement::create([
            'product_id' => $this->product->id, 'movement_type' => 'correction', 'quantity_change' => 5,
            'balance_after' => 15, 'unit_cost' => '1000.1234', 'reason' => 'test', 'created_by' => $this->user->id,
        ]);
    }

    private function sale(): Sale
    {
        return Sale::create([
            'receipt_no' => 'T-'.uniqid(), 'sale_date' => now(), 'subtotal' => '1500.00', 'discount' => '0.00',
            'total_amount' => '1500.00', 'amount_paid' => '1500.00', 'credit_amount' => '0.00',
            'status' => 'completed', 'sold_by' => $this->user->id,
        ]);
    }

    public function test_a_ledger_row_can_be_written(): void
    {
        $movement = $this->movement()->refresh();
        $this->assertSame('1000.1234', $movement->unit_cost);
        $this->assertSame(5, $movement->quantity_change);
    }

    public function test_a_ledger_row_cannot_be_updated(): void
    {
        $movement = $this->movement();
        $movement->reason = 'changed';
        $this->expectException(ImmutableRecordException::class);
        $movement->save();
    }

    public function test_a_ledger_row_cannot_be_deleted(): void
    {
        $this->expectException(ImmutableRecordException::class);
        $this->movement()->delete();
    }

    public function test_bulk_ledger_update_delete_and_increment_are_refused(): void
    {
        $this->movement();
        foreach ([
            fn () => StockMovement::query()->update(['reason' => 'x']),
            fn () => StockMovement::query()->delete(),
            fn () => StockMovement::query()->increment('balance_after'),
            fn () => StockMovement::query()->forceDelete(),
        ] as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Bulk attempt {$i} was not refused.");
            } catch (ImmutableRecordException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, StockMovement::count());
    }

    public function test_financial_records_are_never_deleted_but_may_be_cancelled(): void
    {
        $sale = $this->sale();
        $payment = Payment::create(['sale_id' => $sale->id, 'method' => 'cash', 'amount' => '1500.00', 'received_by' => $this->user->id, 'paid_at' => now()]);

        foreach ([fn () => $sale->delete(), fn () => Sale::query()->delete(), fn () => $payment->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('A financial record was deleted.');
            } catch (ImmutableRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $sale->update(['status' => 'cancelled', 'cancelled_by' => $this->user->id, 'cancelled_at' => now(), 'cancel_reason' => 'test']);
        $this->assertSame('cancelled', $sale->refresh()->status->value);
    }

    public function test_users_are_never_deleted(): void
    {
        $this->expectException(ImmutableRecordException::class);
        $this->user->delete();
    }

    public function test_truncate_is_refused_on_every_model(): void
    {
        $this->expectException(ImmutableRecordException::class);
        Category::truncate();
    }
}
