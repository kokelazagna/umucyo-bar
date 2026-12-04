<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\FindsRouteRecord;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Legacy product_controller.php `product_collect_input` + product_validator.php
 * `validate_product`, with the legacy messages.
 *
 * Extra selling units: `units` = list of {id?, name, factor, price?, remove?}.
 * Like the legacy form, rows not listed are left unchanged; a listed row with
 * an id updates that unit (or deletes it when `remove` is true); a row without
 * an id adds a unit. A row with no id, factor and price is ignored (an empty
 * form row). An empty price means base selling price × factor.
 */
class ProductRequest extends FormRequest
{
    use FindsRouteRecord;

    public const UNIT_NAMES = ['bottle', 'can', 'crate', 'pack'];   // product_model.php product_unit_names()

    public const BASE_UNITS = ['bottle', 'can'];                    // product_model.php product_base_units()

    /** @var list<array{id: int, name: string, factor: string|int, price: string, remove: bool}> */
    private array $rows = [];

    public function authorize(): bool
    {
        return true; // role: route middleware `can:catalog.manage`; record: ProductPolicy
    }

    protected function prepareForValidation(): void
    {
        $this->ensureRouteRecordExists('product', Product::class);
        $status = $this->input('status');
        // legacy post_text('base_unit', 'bottle') / post_text('min_stock', '0'): the default
        // applies only when the field is missing; a field sent empty is an error
        $this->merge([
            'base_unit' => $this->has('base_unit') ? $this->input('base_unit') : 'bottle',
            'min_stock' => $this->has('min_stock') ? $this->input('min_stock') : '0',
            // an unknown status becomes 'active' (validator intent; legacy stored '' – B4 report §3)
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : 'active',
        ]);
    }

    public function rules(): array
    {
        // category_id ownership (scoped lookup) and the unit rows are checked in after()
        return [
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'min:1'],
            'brand' => ['nullable', 'string', 'max:80'],
            'barcode' => ['nullable', 'string', 'max:50'],
            'base_unit' => ['required', 'in:'.implode(',', self::BASE_UNITS)],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'selling_price' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'min_stock' => ['required', 'regex:/^\d+$/', 'integer', 'max:1000000'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', 'in:active,inactive'],
            'units' => ['nullable', 'array', 'max:20'],
            'units.*' => ['array'],
        ];
    }

    public function messages(): array
    {
        $name = 'Product name is required (maximum 120 characters).';

        return [
            'name.required' => $name, 'name.string' => $name, 'name.max' => $name,
            'category_id.*' => 'Choose a category.',
            'brand.*' => 'Brand is too long (maximum 80 characters).',
            'barcode.*' => 'Barcode is too long (maximum 50 characters).',
            'base_unit.*' => 'Choose a valid base unit.',
            'purchase_price.*' => 'Purchase price must be a number of 0 or more.',
            'selling_price.*' => 'Selling price must be a number greater than 0.',
            'min_stock.*' => 'Minimum stock must be a whole number of 0 or more.',
            'expiry_date.*' => 'Expiry date is not valid.',
            'units.*' => 'Choose a valid selling unit.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();

            // The category must belong to this organization (any status, like legacy find_category).
            if (! $errors->has('category_id') && ! Category::query()->whereKey((int) $this->input('category_id'))->exists()) {
                $errors->add('category_id', 'Choose a category.');
            }

            $this->rows = $this->collectRows();
            $productId = (int) $this->route('product');
            $own = $productId > 0
                ? ProductUnit::query()->where('product_id', $productId)->where('is_base', false)->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];

            $seen = [(string) $this->input('base_unit') => true];
            foreach ($this->rows as $row) {
                if ($row['id'] > 0 && ! in_array($row['id'], $own, true)) {
                    // legacy silently skipped a unit of another product; the API refuses it (B4 report §3)
                    $errors->add('units', 'That selling unit was not found.');

                    continue;
                }
                if ($row['remove']) {
                    continue;
                }
                $name = $row['name'];
                if (! in_array($name, self::UNIT_NAMES, true)) {
                    $errors->add('units', 'Choose a valid selling unit.');
                } elseif (isset($seen[$name])) {
                    $errors->add('units', 'The unit "'.$name.'" is listed more than once (or equals the base unit).');
                }
                $seen[$name] = true;

                $factor = (string) $row['factor'];
                if (! ctype_digit($factor) || (int) $factor < 2 || (int) $factor > 1000) {
                    $errors->add('units', 'Units per '.$name.' must be a whole number from 2 to 1000.');
                }
                if ($row['price'] !== '' && (! is_numeric($row['price']) || (float) $row['price'] < 0)) {
                    $errors->add('units', 'Price per '.$name.' must be a number of 0 or more.');
                }
            }
        }];
    }

    /** @return list<array{id: int, name: string, factor: string, price: string, remove: bool}> */
    private function collectRows(): array
    {
        $selling = $this->input('selling_price');
        $rows = [];
        foreach ((array) $this->input('units', []) as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $id = (int) ($raw['id'] ?? 0);
            $name = strtolower(trim((string) ($raw['name'] ?? '')));
            $factor = trim((string) ($raw['factor'] ?? ''));
            $price = trim((string) ($raw['price'] ?? ''));
            if ($id === 0 && $factor === '' && $price === '') {
                continue; // empty new row
            }
            $remove = $id > 0 && filter_var($raw['remove'] ?? false, FILTER_VALIDATE_BOOL);
            if (! $remove && $price === '') {
                // no price typed: base price × units per pack
                $price = is_numeric($selling) && ctype_digit($factor) ? (string) ((float) $selling * (int) $factor) : '0';
            }
            $rows[] = ['id' => $id, 'name' => $name, 'factor' => $factor, 'price' => $price, 'remove' => $remove];
        }

        return $rows;
    }

    /**
     * Validated values in the types the legacy app saves (product_collect_input).
     *
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        return [
            'category_id' => (int) $this->input('category_id'),
            'name' => (string) $this->input('name'),
            'brand' => $this->filled('brand') ? (string) $this->input('brand') : null,
            'barcode' => $this->filled('barcode') ? (string) $this->input('barcode') : null,
            'base_unit' => (string) $this->input('base_unit'),
            'purchase_price' => number_format((float) $this->input('purchase_price'), 2, '.', ''),
            'selling_price' => number_format((float) $this->input('selling_price'), 2, '.', ''),
            'min_stock' => (int) $this->input('min_stock'),
            'expiry_date' => $this->filled('expiry_date') ? (string) $this->input('expiry_date') : null,
            'status' => (string) $this->input('status'),
        ];
    }

    /** @return list<array{id: int, name: string, factor: int, price: string, remove: bool}> */
    public function unitRows(): array
    {
        return array_map(fn (array $row) => $row['remove'] ? [...$row, 'factor' => 0] : [
            ...$row,
            'factor' => (int) $row['factor'],
            'price' => number_format((float) $row['price'], 2, '.', ''),
        ], $this->rows);
    }
}
