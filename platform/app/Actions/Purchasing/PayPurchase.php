<?php

namespace App\Actions\Purchasing;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Legacy purchase_service.php pay_purchase: ONE transaction, the purchase
 * FOR UPDATE (pending or confirmed; a cancelled purchase cannot be paid),
 * then RecordSupplierPayment (the cash session is locked after the purchase).
 */
class PayPurchase
{
    use LocksPurchase;

    public function __construct(private readonly RecordSupplierPayment $pay) {}

    public function __invoke(int $purchaseId, string $amount, string $method, int $userId): void
    {
        DB::transaction(function () use ($purchaseId, $amount, $method, $userId): void {
            $purchase = $this->lockPurchase($purchaseId);
            if ($purchase->status->value === 'cancelled') {
                throw ValidationException::withMessages(['purchase' => 'Cannot pay a cancelled purchase.']);
            }
            ($this->pay)($purchase, $amount, $method, $userId);
        });
    }
}
