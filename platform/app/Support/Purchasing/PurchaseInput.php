<?php

namespace App\Support\Purchasing;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Supplier;
use App\Services\CostingService;
use App\Services\Money;

/**
 * The purchase form, read and checked exactly like legacy
 * purchase_controller.php `purchase_collect_input` + purchase_validator.php:
 * same checks, same order, same messages, every error collected. Lines are
 * `items: [{product_id, unit_id, quantity, unit_cost}]` (legacy: parallel
 * arrays); a line with no product, quantity or cost is skipped.
 *
 * Reads only the current organization (tenant-scoped models): a foreign
 * supplier, product or unit is reported exactly like a missing one.
 */
final class PurchaseInput
{
    public const PAYMENT_METHODS = ['cash', 'mobile_money', 'bank']; // legacy payment_methods()

    /** B5 boundary (B5 report §1): supplier payments are built once, on the B6 CashLedger. */
    public const PAYMENT_DEFERRED = 'Paying the supplier when saving a purchase is not available here yet: save the purchase with amount paid 0.';

    /** @var array<string, mixed> */
    public array $header = [];

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var array<string, list<string>> */
    public array $errors = [];

    /** Name of a supplier to create with the purchase ("Other / new supplier…"), or null. */
    public ?string $newSupplier = null;

    public function __construct(private readonly CostingService $costing) {}

    /** @param  array<string, mixed>  $in */
    public function collect(array $in): self
    {
        $this->header = [
            'supplier_id' => 0,
            'purchase_date' => self::text($in, 'purchase_date'),
            'notes' => self::text($in, 'notes'),
            'amount_paid' => self::text($in, 'amount_paid', '0'),
            'payment_method' => self::text($in, 'payment_method', 'cash'),
            'total' => '0.00',
        ];

        $this->supplier($in);
        $this->headerRules();
        $this->lines($in);
        $this->amountPaid();
        $this->header['notes'] = $this->header['notes'] !== '' ? $this->header['notes'] : null;

        return $this;
    }

    public function failed(): bool
    {
        return $this->errors !== [];
    }

    private function supplier(array $in): void
    {
        if (self::text($in, 'supplier_id') === '__other__') {
            // legacy resolve_or_create_supplier (supplier_service.php:13)
            $name = self::text($in, 'supplier_other');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
                $this->fail('supplier_id', 'Type the supplier name (2 to 120 characters).');

                return;
            }
            $found = Supplier::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if ($found === null) {
                $this->newSupplier = $name; // created by CreatePurchase, in its transaction (B5 report §3)

                return;
            }
            $supplier = $found;
        } else {
            $supplier = Supplier::query()->find((int) self::text($in, 'supplier_id', '0'));
        }
        $this->header['supplier_id'] = (int) ($supplier?->id ?? 0);
        if ($supplier === null || $supplier->status->value !== 'active') {
            $this->fail('supplier_id', 'Choose an active supplier.');
        }
    }

    /** legacy validate_purchase_header */
    private function headerRules(): void
    {
        $date = $this->header['purchase_date'];
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->fail('purchase_date', 'Purchase date is not valid.');
        } elseif ($date > now()->format('Y-m-d')) {
            $this->fail('purchase_date', 'Purchase date cannot be in the future.');
        }
        if (mb_strlen($this->header['notes']) > 255) {
            $this->fail('notes', 'Notes are too long (maximum 255 characters).');
        }
        if (! in_array($this->header['payment_method'], self::PAYMENT_METHODS, true)) {
            $this->fail('payment_method', 'Choose a payment method.');
        }
    }

    private function lines(array $in): void
    {
        // Active products of this organization and their units (legacy get_active_products + get_units_for_products).
        $products = Product::query()->where('status', 'active')->get(['id'])->keyBy('id');
        $units = ProductUnit::query()->whereIn('product_id', $products->keys())->get(['id', 'product_id', 'conversion_factor'])->keyBy('id');

        $total = '0';
        foreach (is_array($in['items'] ?? null) ? $in['items'] : [] as $line) {
            $line = is_array($line) ? $line : [];
            $productId = (int) self::text($line, 'product_id', '0');
            $unitId = (int) self::text($line, 'unit_id', '0');
            $qty = self::text($line, 'quantity');
            $cost = self::text($line, 'unit_cost');
            $row = ['product_id' => $productId, 'unit_id' => $unitId, 'quantity' => $qty, 'unit_cost' => $cost];
            if ($productId === 0 && $qty === '' && $cost === '') {
                continue; // empty row
            }
            $lineNo = count($this->rows) + 1;

            $unit = null;
            if (! $products->has($productId)) {
                $this->fail('items', "Line {$lineNo}: choose an active product.");
            } else {
                $candidate = $units->get($unitId);
                $unit = $candidate !== null && (int) $candidate->product_id === $productId ? $candidate : null;
                if ($unit === null) {
                    $this->fail('items', "Line {$lineNo}: choose a valid unit for this product.");
                }
            }
            // legacy validate_purchase_line
            $qtyOk = ctype_digit($qty);
            if (! $qtyOk || (int) $qty < 1 || (int) $qty > 100000) {
                $this->fail('items', "Line {$lineNo}: quantity must be a whole number from 1 to 100000.");
            }
            $costOk = is_numeric($cost);
            if (! $costOk || Money::cmp($cost, '0') < 0 || Money::cmp($cost, '100000000') > 0) {
                $this->fail('items', "Line {$lineNo}: unit cost must be a number of 0 or more.");
            }

            if ($unit !== null && $qtyOk && $costOk) {
                $factor = (int) $unit->conversion_factor;
                $row['quantity'] = (int) $qty;
                $row['base_quantity'] = (int) $qty * $factor;                          // quantity in bottles / cans
                $row['cost_per_base'] = $this->costing->costPerBaseUnit($cost, $factor); // cost of ONE bottle / can
                $row['total'] = $this->costing->lineTotal((int) $qty, $cost);
                $row['unit_cost'] = Money::round($cost, 2);
                $total = Money::add($total, $row['total']);
            }
            $this->rows[] = $row;
        }

        if ($this->rows === []) {
            $this->fail('items', 'Add at least one product to the purchase.');
        }
        $this->header['total'] = Money::round($total, 2);
    }

    /** legacy validate_purchase_amount_paid, then the B5 payment boundary */
    private function amountPaid(): void
    {
        $paid = $this->header['amount_paid'];
        if (! is_numeric($paid) || Money::cmp($paid, '0') < 0) {
            $this->fail('amount_paid', 'Amount paid must be a number of 0 or more.');
        } elseif (Money::cmp($paid, $this->header['total']) > 0) {
            $this->fail('amount_paid', 'Amount paid cannot be more than the purchase total.');
        } elseif (Money::cmp($paid, '0') > 0) {
            $this->fail('amount_paid', self::PAYMENT_DEFERRED);
        }
    }

    private function fail(string $key, string $message): void
    {
        $this->errors[$key][] = $message;
    }

    /**
     * legacy post_text(): a trimmed string, or the default when the field is
     * missing; JSON numbers are read as their text. A field sent empty arrives
     * as null (ConvertEmptyStringsToNull) and reads as '', like legacy.
     */
    private static function text(array $in, string $key, string $default = ''): string
    {
        $value = $in[$key] ?? null;

        return match (true) {
            is_string($value) => trim($value),
            $value === null && array_key_exists($key, $in) => '',
            is_int($value), is_float($value) => (string) $value,
            default => $default,
        };
    }
}
