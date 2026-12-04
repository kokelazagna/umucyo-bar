<?php

namespace App\Reports;

use App\Models\Customer;
use App\Services\Money;
use Illuminate\Support\Facades\DB;

/**
 * The customer debt statement, Option A (P-026,
 * docs/reports/B6_CUSTOMER_STATEMENT_DECISION.md): what the legacy
 * customer_statement was written to do, without its defects.
 *
 * - Debits: each credit sale that is NOT cancelled (`customer_debts`, date
 *   `created_at`, "Credit sale", reference = receipt number, original amount).
 *   A cancelled credit sale never had repayments (legacy cancel_sale refuses
 *   it), so leaving it out keeps the balance right.
 * - Credits: each repayment (`debt_payments`, date `paid_at`,
 *   "Payment ({method})", reference = reference + note).
 * - Order: date, then debits before credits, then id (legacy compare_ledger_rows).
 * - Over the FULL history (legacy paged each list separately); an optional
 *   period from/to (Y-m-d) starts with an opening balance = everything before
 *   `from`. Exact decimals.
 * - The balance over the full history is compared with customers.current_debt;
 *   a difference is REPORTED (`reconciliation_difference`), never corrected.
 *
 * Every query is scoped to the current organization (customer via the
 * tenant-scoped model; joins match organization_id).
 */
final class CustomerStatement
{
    /** @return array<string, mixed> */
    public function build(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $org = (int) $customer->organization_id;
        $rows = [];
        foreach (DB::select("SELECT d.id, d.created_at AS date, s.receipt_no AS ref, d.original_amount AS amount
                               FROM customer_debts d JOIN sales s ON s.id = d.sale_id AND s.organization_id = d.organization_id
                              WHERE d.customer_id = ? AND d.organization_id = ? AND d.status <> 'cancelled'", [$customer->id, $org]) as $d) {
            $rows[] = ['date' => (string) $d->date, 'kind' => 0, 'id' => (int) $d->id, 'type' => 'Credit sale',
                'ref' => (string) $d->ref, 'debit' => Money::round((string) $d->amount, 2), 'credit' => '0.00'];
        }
        foreach (DB::select('SELECT id, paid_at AS date, method, reference, notes, amount FROM debt_payments
                              WHERE customer_id = ? AND organization_id = ?', [$customer->id, $org]) as $p) {
            $rows[] = ['date' => (string) $p->date, 'kind' => 1, 'id' => (int) $p->id, 'type' => 'Payment ('.$p->method.')',
                'ref' => trim(($p->reference ?: '').' '.($p->notes ?: '')), 'debit' => '0.00', 'credit' => Money::round((string) $p->amount, 2)];
        }
        usort($rows, fn (array $a, array $b) => [$a['date'], $a['kind'], $a['id']] <=> [$b['date'], $b['kind'], $b['id']]);

        $opening = '0';
        $balance = '0';
        $ledger = [];
        foreach ($rows as $row) {
            $day = substr($row['date'], 0, 10);
            $balance = Money::add($balance, Money::sub($row['debit'], $row['credit']));
            if ($from !== null && $day < $from) {
                $opening = $balance;

                continue;
            }
            if ($to !== null && $day > $to) {
                continue;
            }
            $row['balance'] = Money::round($balance, 2);
            unset($row['kind']);
            $ledger[] = $row;
        }
        $closing = $ledger === [] ? Money::round($opening, 2) : end($ledger)['balance'];
        $fullBalance = Money::round($balance, 2);
        $currentDebt = Money::round((string) $customer->getRawOriginal('current_debt'), 2);

        return [
            'period' => ['from' => $from, 'to' => $to],
            'opening_balance' => Money::round($opening, 2),
            'ledger' => $ledger,
            'closing_balance' => $closing,
            'balance_all_time' => $fullBalance,
            'current_debt' => $currentDebt,
            'reconciliation_difference' => Money::round(Money::sub($currentDebt, $fullBalance), 2),
        ];
    }
}
