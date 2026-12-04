<?php

namespace App\Services;

/**
 * The legacy cost formulas (BUSINESS_LOGIC_CATALOG W5/W6/W7), on decimal
 * strings. Same formulas, same rounding points, same stored precision:
 *
 * - purchase line (purchase_controller.php purchase_collect_input):
 *   base quantity = qty × factor; cost per base unit = round(cost / factor, 4);
 *   line total = round(qty × cost, 2); stored unit cost = cost to 2 decimals.
 * - receipt WAC (purchase_service.php confirm_purchase):
 *   newAvg = newQty > 0 ? ((oldQty × oldAvg) + (addQty × cost)) / newQty : cost, stored to 4 decimals.
 * - reversal WAC (purchase_service.php cancel_purchase):
 *   newAvg = newQty > 0 ? max(0, ((qty × avg) − (remove × cost)) / newQty) : avg, stored to 4 decimals.
 */
final class CostingService
{
    public function costPerBaseUnit(string $unitCost, int $factor): string
    {
        return Money::round(Money::div($unitCost, $factor), 4);
    }

    public function lineTotal(int $quantity, string $unitCost): string
    {
        return Money::round(Money::mul($quantity, $unitCost), 2);
    }

    public function receiptAverage(int $oldQty, string $oldAvg, int $addQty, string $cost): string
    {
        $newQty = $oldQty + $addQty;
        if ($newQty <= 0) {
            return Money::round($cost, 4);
        }

        return Money::round(Money::div(Money::add(Money::mul($oldQty, $oldAvg), Money::mul($addQty, $cost)), $newQty), 4);
    }

    public function reversalAverage(int $qty, string $avg, int $remove, string $cost): string
    {
        $newQty = $qty - $remove;
        if ($newQty <= 0) {
            return Money::round($avg, 4);
        }
        $value = Money::div(Money::sub(Money::mul($qty, $avg), Money::mul($remove, $cost)), $newQty);

        return Money::round(Money::max('0', $value), 4);
    }
}
