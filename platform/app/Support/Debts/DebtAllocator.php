<?php

namespace App\Support\Debts;

use App\Services\Money;

/**
 * W21 allocation (legacy debt_service.php pay_customer_debt): the payment
 * goes to the OLDEST open/partial debt first (by id). Each debt gets
 * min(left, balance); a balance of 0.009 or less becomes 0 and `paid`,
 * otherwise `partial`. Pure: no database, unit-tested.
 */
final class DebtAllocator
{
    /**
     * @param  list<array{id: int, paid_amount: string, balance: string}>  $debts  ordered by id
     * @return list<array{id: int, paid_amount: string, balance: string, status: string}> only the debts that change
     */
    public static function allocate(array $debts, string $amount): array
    {
        $left = Money::round($amount, 2);
        $changes = [];
        foreach ($debts as $debt) {
            if (Money::cmp($left, '0.009') <= 0) {
                break;
            }
            $balance = Money::round($debt['balance'], 2);
            $pay = Money::round(Money::cmp($left, $balance) <= 0 ? $left : $balance, 2);
            $newPaid = Money::round(Money::add($debt['paid_amount'], $pay), 2);
            $newBalance = Money::round(Money::sub($balance, $pay), 2);
            $status = Money::cmp($newBalance, '0.009') <= 0 ? 'paid' : 'partial';
            $changes[] = ['id' => $debt['id'], 'paid_amount' => $newPaid, 'balance' => $status === 'paid' ? '0.00' : $newBalance, 'status' => $status];
            $left = Money::round(Money::sub($left, $pay), 2);
        }

        return $changes;
    }
}
