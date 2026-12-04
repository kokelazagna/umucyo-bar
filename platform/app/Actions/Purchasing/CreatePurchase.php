<?php

namespace App\Actions\Purchasing;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\Money;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Catalog\LegacyCodes;
use App\Support\Purchasing\PurchaseInput;
use App\Support\Tenancy\OrganizationScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * W5: save a purchase as PENDING (legacy purchase_service.php create_purchase
 * + purchase_controller.php purchase_store). Stock is NOT touched here: it
 * only increases when the purchase is confirmed.
 *
 * ONE transaction: (a supplier typed on the form), the purchase row
 * (reference PUR-YYYYMMDD-NNNN, amount_paid 0, balance = total, pending),
 * its lines, the "amount paid now" through RecordSupplierPayment (B6:
 * cash comes out of the open session) and the `purchase_create` audit
 * (legacy writes it after the payment). Up to 3 attempts when two saves
 * compute the same reference (legacy retry).
 */
class CreatePurchase
{
    public function __construct(private readonly AuditLogger $audit, private readonly RecordSupplierPayment $pay) {}

    /** legacy next_purchase_reference(): a GLOBAL per-day counter (reference_no keeps a global UNIQUE key). */
    public static function nextReference(): string
    {
        $prefix = 'PUR-'.now()->format('Ymd').'-';
        $next = (int) Purchase::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('reference_no', 'like', $prefix.'%')
            ->selectRaw('COALESCE(MAX(CAST(SUBSTRING(reference_no, 14) AS UNSIGNED)), 0) + 1 AS next_no')
            ->value('next_no');

        return $prefix.str_pad((string) max(1, $next), 4, '0', STR_PAD_LEFT);
    }

    public function __invoke(PurchaseInput $input, int $userId): Purchase
    {
        if ($input->failed()) {
            throw new LogicException('CreatePurchase needs a valid PurchaseInput.');
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Purchase => $this->save($input, $userId));
            } catch (QueryException $e) {
                if (! DatabaseErrors::isDuplicate($e, 'reference_no') || $attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    private function save(PurchaseInput $input, int $userId): Purchase
    {
        $h = $input->header;
        $supplierId = $h['supplier_id'];
        if ($input->newSupplier !== null) {
            // legacy resolve_or_create_supplier, here inside the purchase transaction
            $supplier = Supplier::create([
                'supplier_code' => LegacyCodes::nextSupplierCode(),
                'name' => $input->newSupplier,
                'business_name' => null, 'phone' => null, 'email' => null, 'address' => null,
                'status' => 'active',
            ]);
            $supplierId = $supplier->id;
            $this->audit->record('supplier_create', $userId, 'supplier', $supplier->id, $input->newSupplier.' (added from the purchase form)');
        }

        $reference = self::nextReference();
        $purchase = Purchase::create([
            'reference_no' => $reference,
            'supplier_id' => $supplierId,
            'purchase_date' => $h['purchase_date'],
            'total_cost' => $h['total'],
            'amount_paid' => '0',
            'balance' => $h['total'],
            'status' => 'pending',
            'notes' => $h['notes'],
            'created_by' => $userId,
        ]);

        foreach ($input->rows as $r) {
            PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'product_id' => $r['product_id'],
                'unit_id' => $r['unit_id'],
                'quantity' => $r['quantity'],
                'base_quantity' => $r['base_quantity'],
                'unit_cost' => $r['unit_cost'],
                'cost_per_base_unit' => $r['cost_per_base'],
                'total_cost' => $r['total'],
            ]);
        }

        if (Money::cmp($h['amount_paid'], '0') > 0) {
            // legacy create_purchase: paid on a purchase that has nothing paid yet
            ($this->pay)($purchase, $h['amount_paid'], $h['payment_method'], $userId, 'amount_paid');
        }

        $this->audit->record('purchase_create', $userId, 'purchase', $purchase->id, $reference.' total '.$h['total']);

        return $purchase;
    }
}
