<?php

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\AuditLogger;
use App\Support\Catalog\DatabaseErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W2 update: the product and its selling units in ONE transaction (legacy
 * product_service.php:45 `update_product`), then the `price_change` and
 * `product_update` audit rows (product_controller.php `product_save`).
 *
 * Stock quantity and avg_cost are never changed here. The product row is
 * locked for the transaction (legacy did not lock; same result, safer).
 */
class UpdateProduct
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  ProductRequest::productData()
     * @param  list<array{id: int, name: string, factor: int, price: string, remove: bool}>  $units
     */
    public function __invoke(Product $product, array $data, array $units, ?int $userId): Product
    {
        try {
            [$product, $old] = DB::transaction(function () use ($product, $data, $units): array {
                /** @var Product $locked */
                $locked = Product::query()->lockForUpdate()->findOrFail($product->getKey());
                $old = ['selling_price' => $locked->selling_price, 'purchase_price' => $locked->purchase_price];

                $locked->fill($data)->save();
                $id = $locked->getKey();

                // 1. removals first (frees unit names)
                foreach ($units as $unit) {
                    if ($unit['id'] > 0 && $unit['remove']) {
                        try {
                            ProductUnit::query()->whereKey($unit['id'])->where('product_id', $id)->where('is_base', false)->delete();
                        } catch (QueryException $e) {
                            if (DatabaseErrors::isReferenced($e)) {
                                throw ValidationException::withMessages(['units' => 'A selling unit that is already used in purchases or sales cannot be removed.']);
                            }
                            throw $e;
                        }
                    }
                }

                // 2. the base unit follows the product's base unit and selling price
                ProductUnit::query()->where('product_id', $id)->where('is_base', true)
                    ->update(['unit_name' => $data['base_unit'], 'selling_price' => $data['selling_price']]);

                // 3. update existing / insert new extra units
                foreach ($units as $unit) {
                    if ($unit['remove']) {
                        continue;
                    }
                    $values = ['unit_name' => $unit['name'], 'conversion_factor' => $unit['factor'], 'selling_price' => $unit['price']];
                    if ($unit['id'] > 0) {
                        ProductUnit::query()->whereKey($unit['id'])->where('product_id', $id)->where('is_base', false)->update($values);
                    } else {
                        ProductUnit::create([...$values, 'product_id' => $id, 'is_base' => false]);
                    }
                }

                return [$locked, $old];
            });
        } catch (QueryException $e) {
            throw ProductErrors::fromDatabase($e);
        }

        // Price changes are written to the audit log (legacy wording).
        $changes = [];
        if ((float) $old['selling_price'] != (float) $data['selling_price']) {
            $changes[] = 'selling price '.$old['selling_price'].' -> '.$data['selling_price'];
        }
        if ((float) $old['purchase_price'] != (float) $data['purchase_price']) {
            $changes[] = 'purchase price '.$old['purchase_price'].' -> '.$data['purchase_price'];
        }
        if ($changes) {
            $this->audit->record('price_change', $userId, 'product', $product->id, $data['name'].': '.implode('; ', $changes));
        }
        $this->audit->record('product_update', $userId, 'product', $product->id, $data['name']);

        return $product;
    }
}
