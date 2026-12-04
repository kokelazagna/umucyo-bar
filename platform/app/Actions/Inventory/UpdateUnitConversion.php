<?php

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\ProductUnit;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * W3: change one selling unit's conversion factor and/or price (legacy
 * settings_service.php:16 `update_unit_conversion`), in ONE transaction:
 * lock the unit and its product, update, append product_price_history
 * ('unit_changed', reason, user) and audit `unit_conversion_change`.
 *
 * The base unit always has factor 1 and its price is the product's selling
 * price. Completed sales and rounds keep their own snapshots, so history is
 * never rewritten.
 */
class UpdateUnitConversion
{
    public function __construct(private readonly AuditLogger $audit) {}

    public static function findUnit(int $unitId, bool $lock = false): ?ProductUnit
    {
        $query = ProductUnit::query()
            ->select('product_units.*')
            ->join('products', 'products.id', '=', 'product_units.product_id')
            ->where('products.organization_id', TenantContext::current()->require())
            ->whereKey($unitId);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function __invoke(int $unitId, int $factor, float $price, int $userId, ?string $reason): ProductUnit
    {
        if ($factor < 1 || $factor > 1000) {
            throw ValidationException::withMessages(['factor' => 'The conversion factor must be a whole number from 1 to 1000.']);
        }
        if ($price < 0) {
            throw ValidationException::withMessages(['price' => 'The price cannot be negative.']);
        }

        return DB::transaction(function () use ($unitId, $factor, $price, $userId, $reason): ProductUnit {
            $unit = self::findUnit($unitId, lock: true) ?? throw new NotFoundHttpException('That selling unit was not found.');
            /** @var Product $product */
            $product = Product::query()->findOrFail($unit->product_id);

            $isBase = $unit->is_base;
            if ($isBase && $factor !== 1) {
                throw ValidationException::withMessages(['factor' => 'The base unit ('.$unit->unit_name.') always has a factor of 1.']);
            }
            if (! $isBase && $factor < 2) {
                throw ValidationException::withMessages(['factor' => 'A crate or pack must contain at least 2 '.$product->base_unit.'s.']);
            }

            $oldFactor = (int) $unit->conversion_factor;
            $oldPrice = (float) $unit->selling_price;

            if ($isBase) {
                Product::query()->whereKey($product->getKey())->update(['selling_price' => $price]);
            }
            ProductUnit::query()->whereKey($unitId)->update([
                'unit_name' => $unit->unit_name,
                'conversion_factor' => $isBase ? 1 : $factor,
                'selling_price' => $price,
            ]);

            ProductPriceHistory::create([
                'product_id' => $product->getKey(),
                'unit_id' => $unitId,
                'unit_name' => $unit->unit_name,
                'conversion_factor' => $factor,
                'selling_price' => $price,
                'previous_factor' => $oldFactor,
                'previous_price' => $oldPrice,
                'change_kind' => 'unit_changed',
                'reason' => $reason !== null ? mb_substr($reason, 0, 255) : null,
                'changed_by' => $userId,
            ]);

            $this->audit->record('unit_conversion_change', $userId, 'product', (int) $product->getKey(),
                $product->name.' / '.$unit->unit_name.': '.$oldFactor.' -> '.$factor
                .', price '.number_format($oldPrice, 0).' -> '.number_format($price, 0).' RWF'
                .($reason ? ' ('.$reason.')' : ''));

            return $unit->refresh();
        });
    }
}
