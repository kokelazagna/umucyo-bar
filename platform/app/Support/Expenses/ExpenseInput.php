<?php

namespace App\Support\Expenses;

use App\Models\ExpenseCategory;
use App\Services\Money;
use App\Support\Http\LegacyInput;
use App\Support\Purchasing\PurchaseInput;

/**
 * The expense form, read and checked like legacy expense_controller.php
 * `expense_store` + expense_validator.php `validate_expense`.
 *
 * 1. "Other / New…" (`category_id` = `__other__`): the typed name must have
 *    2–80 characters, else ONLY that message (legacy flashes and stops). An
 *    existing category of this organization with that name (any case) is
 *    reused; otherwise CreateExpense creates it inside the expense
 *    transaction (P-023 M6; legacy creates it at once).
 * 2. Every validate_expense error collected, legacy order and wording.
 *    A category of another organization (or unknown) counts as "no category"
 *    (P-025, the same fix as legacy since 2026-12-04).
 */
final class ExpenseInput
{
    /** @var array{category_id: int, description: string, amount: string, payment_method: string, expense_date: string} */
    public array $data = ['category_id' => 0, 'description' => '', 'amount' => '', 'payment_method' => '', 'expense_date' => ''];

    /** Name of a category to create with the expense, or null. */
    public ?string $newCategory = null;

    /** @var array<string, list<string>> */
    public array $errors = [];

    /** @param  array<string, mixed>  $in */
    public function collect(array $in): self
    {
        $categoryId = 0;
        if (LegacyInput::text($in, 'category_id') === '__other__') {
            $name = LegacyInput::text($in, 'category_other');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
                $this->errors['category_id'][] = 'Type the category name (2 to 80 characters).';

                return $this;
            }
            $found = ExpenseCategory::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if ($found === null) {
                $this->newCategory = $name;
                $categoryId = -1; // "a category" for the checks below; created by CreateExpense
            } else {
                $categoryId = (int) $found->id;
            }
        } else {
            $id = (int) LegacyInput::text($in, 'category_id', '0');
            $categoryId = $id > 0 && ExpenseCategory::query()->whereKey($id)->exists() ? $id : 0;
        }

        $this->data = [
            'category_id' => $categoryId,
            'description' => LegacyInput::text($in, 'description'),
            'amount' => LegacyInput::text($in, 'amount'),
            'payment_method' => LegacyInput::text($in, 'payment_method'),
            'expense_date' => LegacyInput::text($in, 'expense_date'),
        ];
        $d = $this->data;

        if ($d['category_id'] === 0) {
            $this->fail('category_id', 'Choose an expense category.');
        }
        if (mb_strlen($d['description']) < 3 || mb_strlen($d['description']) > 255) {
            $this->fail('description', 'Description is required (3 to 255 characters).');
        }
        if (! LegacyInput::positiveAmount($d['amount']) || Money::cmp($d['amount'], '1000000000') > 0) {
            $this->fail('amount', 'Amount must be a number greater than 0.');
        }
        if (! in_array($d['payment_method'], PurchaseInput::PAYMENT_METHODS, true)) {
            $this->fail('payment_method', 'Choose a payment method.');
        }
        $date = $d['expense_date'];
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $this->fail('expense_date', 'Expense date is not valid.');
        } elseif ($date > now()->format('Y-m-d')) {
            $this->fail('expense_date', 'Expense date cannot be in the future.');
        }
        if (! $this->failed()) {
            $this->data['amount'] = Money::round($d['amount'], 2);
        }

        return $this;
    }

    public function failed(): bool
    {
        return $this->errors !== [];
    }

    private function fail(string $key, string $message): void
    {
        $this->errors[$key][] = $message;
    }
}
