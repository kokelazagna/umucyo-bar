<?php

namespace App\Support\Sync;

use App\Models\Category;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\CashLedger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

/**
 * The offline cache (legacy sync_service.php sync_snapshot, :32-92), for the
 * organization of the session only (every model is tenant-scoped).
 *
 * P-046: the JSON types stay the legacy ones (offline.js and pos.js do
 * arithmetic on them): ids, stock and factors are integers; prices, credit
 * limits, debts and the expected cash are JSON numbers (PHP floats of the
 * 2-decimal database values), never strings.
 *
 * P-048 / P-049 Y1: customers only for customers.manage, the cash session only
 * for cash.operate, the expense categories only for expenses.manage. Every key
 * stays in the answer (empty list or null).
 */
final class SyncSnapshot
{
    /** Legacy get_active_products reads page 1 of 1,000 (product_model.php:57-60). */
    public const PRODUCT_LIMIT = 1000;

    public function __construct(private readonly CashLedger $cash) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        return [
            'products' => $this->products(),
            'categories' => Category::query()->where('status', 'active')->orderBy('name')->orderBy('id')->get(['id', 'name'])
                ->map(fn (Category $c): array => ['id' => (int) $c->id, 'name' => $c->name])->all(),
            'customers' => Gate::allows('customers.manage') ? $this->customers() : [],
            'expense_categories' => Gate::allows('expenses.manage')
                ? ExpenseCategory::query()->where('status', 'active')->orderBy('id')->get(['id', 'name'])
                    ->map(fn (ExpenseCategory $c): array => ['id' => (int) $c->id, 'name' => $c->name])->all()
                : [],
            'cash_session' => Gate::allows('cash.operate') ? $this->cashSession() : null,
            'server_time' => now()->format('Y-m-d H:i:s'),
        ];
    }

    /** @return list<array<string, mixed>> legacy order: newest first (created_at, id), units by conversion factor */
    private function products(): array
    {
        $products = Product::query()
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('categories.organization_id', TenantContext::current()->require())
            ->where('products.status', 'active')
            ->orderByDesc('products.created_at')->orderByDesc('products.id')
            ->limit(self::PRODUCT_LIMIT)
            ->get(['products.id', 'products.product_code', 'products.name', 'products.brand', 'products.barcode', 'products.base_unit',
                'products.quantity_in_stock', 'categories.name as category_name']);
        $units = ProductUnit::query()->whereIn('product_id', $products->pluck('id'))
            ->orderBy('conversion_factor')->orderBy('id')
            ->get(['id', 'product_id', 'unit_name', 'conversion_factor', 'selling_price'])
            ->groupBy('product_id');

        $out = [];
        foreach ($products as $p) {
            $list = [];
            foreach ($units->get($p->id, []) as $u) {
                $list[] = ['id' => (int) $u->id, 'name' => $u->unit_name, 'factor' => (int) $u->conversion_factor,
                    'price' => (float) $u->getRawOriginal('selling_price')];
            }
            if ($list === []) {
                continue; // a product without units cannot be sold
            }
            $out[] = [
                'id' => (int) $p->id, 'code' => $p->product_code, 'name' => $p->name,
                'brand' => $p->brand, 'barcode' => $p->barcode, 'base_unit' => $p->getRawOriginal('base_unit'),
                'category' => $p->category_name,
                'stock' => (int) $p->quantity_in_stock, 'units' => $list,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function customers(): array
    {
        return Customer::query()->where('status', 'active')->orderBy('full_name')->orderBy('id')
            ->get(['id', 'customer_code', 'full_name', 'phone', 'credit_limit', 'current_debt'])
            ->map(fn (Customer $c): array => [
                'id' => (int) $c->id, 'code' => $c->customer_code, 'name' => $c->full_name, 'phone' => $c->phone,
                'limit' => (float) $c->getRawOriginal('credit_limit'), 'debt' => (float) $c->getRawOriginal('current_debt'),
            ])->all();
    }

    /** @return array{id: int, opened_at: string, expected: float}|null */
    private function cashSession(): ?array
    {
        $session = $this->cash->openSession();
        if ($session === null) {
            return null;
        }

        return [
            'id' => (int) $session->id,
            'opened_at' => (string) $session->getRawOriginal('opened_at'),
            'expected' => (float) $this->cash->summary($session)->expected,
        ];
    }
}
