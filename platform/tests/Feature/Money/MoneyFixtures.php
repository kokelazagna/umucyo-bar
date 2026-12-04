<?php

namespace Tests\Feature\Money;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Purchasing\PurchasingFixtures;

/** B6 helpers: the till, customers with credit debts (B7 creates them through sales; here a fixture). */
trait MoneyFixtures
{
    use PurchasingFixtures;

    protected function openSession(string $opening = '10000'): int
    {
        return (int) $this->nextRequest()->spa()->postJson('/api/v1/cash/sessions', ['opening_balance' => $opening])
            ->assertCreated()->json('data.id');
    }

    protected function newCustomer(string $limit = '100000'): int
    {
        return (int) $this->nextRequest()->spa()->postJson('/api/v1/customers', ['full_name' => 'Client '.$this->token(), 'phone' => '',
            'address' => '', 'credit_limit' => $limit, 'status' => 'active'])->assertCreated()->json('data.id');
    }

    /**
     * A credit sale as legacy create_sale writes it (sale_model.php
     * insert_customer_debt + update_customer_debt): the sale, its debt (open,
     * balance = credit) and the customer's current debt.
     */
    protected function creditSale(int $organizationId, int $customerId, string $credit, int $userId, string $status = 'open'): int
    {
        $saleId = DB::table('sales')->insertGetId([
            'organization_id' => $organizationId, 'receipt_no' => 'RCT-'.$this->token(), 'customer_id' => $customerId,
            'subtotal' => $credit, 'total_amount' => $credit, 'amount_paid' => 0, 'credit_amount' => $credit,
            'status' => $status === 'cancelled' ? 'cancelled' : 'completed', 'sold_by' => $userId,
        ]);
        $debtId = DB::table('customer_debts')->insertGetId([
            'organization_id' => $organizationId, 'customer_id' => $customerId, 'sale_id' => $saleId,
            'original_amount' => $credit, 'paid_amount' => 0, 'balance' => $status === 'cancelled' ? 0 : $credit, 'status' => $status,
        ]);
        if ($status !== 'cancelled') {
            DB::table('customers')->where('id', $customerId)->where('organization_id', $organizationId)->increment('current_debt', $credit);
        }

        return $debtId;
    }

    /** @return array<string, string> txn_type => SUM for one session */
    protected function cashRows(int $session): array
    {
        return DB::table('cash_transactions')->where('cash_session_id', $session)->orderBy('id')
            ->get(['txn_type', 'direction', 'amount'])->map(fn ($r) => $r->txn_type.'/'.$r->direction.'/'.$r->amount)->all();
    }

    protected function currentOrganization(): int
    {
        return (int) TenantContext::current()->id();
    }
}
