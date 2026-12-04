<?php

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\AuditLogger;
use App\Support\Catalog\LegacyCodes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * W2 create: the product, its base unit (factor 1, the product's selling
 * price) and its extra selling units in ONE transaction (legacy
 * product_service.php:13 `create_product`), then the `product_create` audit
 * row (product_controller.php `product_save`).
 */
class CreateProduct
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  ProductRequest::productData()
     * @param  list<array{id: int, name: string, factor: int, price: string, remove: bool}>  $units
     */
    public function __invoke(array $data, array $units, ?int $userId): Product
    {
        try {
            $product = DB::transaction(function () use ($data, $units): Product {
                $product = Product::create([...$data, 'product_code' => LegacyCodes::nextProductCode()]);

                ProductUnit::create([
                    'product_id' => $product->id,
                    'unit_name' => $data['base_unit'],
                    'conversion_factor' => 1,
                    'selling_price' => $data['selling_price'],
                    'is_base' => true,
                ]);
                foreach ($units as $unit) {
                    if ($unit['remove']) {
                        continue;
                    }
                    ProductUnit::create([
                        'product_id' => $product->id,
                        'unit_name' => $unit['name'],
                        'conversion_factor' => $unit['factor'],
                        'selling_price' => $unit['price'],
                        'is_base' => false,
                    ]);
                }

                return $product;
            });
        } catch (QueryException $e) {
            throw ProductErrors::fromDatabase($e);
        }

        $this->audit->record('product_create', $userId, 'product', $product->id, $data['name']);

        return $product;
    }
}
