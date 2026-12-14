<?php

namespace App\Http\Requests\Tables;

use App\Support\Sales\CheckoutInput;
use App\Support\Tables\SettleInput;
use App\Support\Tables\TabKeys;
use Illuminate\Support\Facades\Gate;

/**
 * Legacy table_settle (:277-331). The idempotency key is required (P-033).
 * Payments: a list of {method, amount, reference}; like the legacy form,
 * an amount that is not a number greater than 0 is left out. The discount is
 * read only for a manager; a non-manager keeps the stored discount (P-035 T3),
 * and so does a manager who sends no discount (U9). A typed "Other" customer
 * name must be 2 to 120 characters (legacy resolve_or_create_customer).
 */
class SettleTabRequest extends TabRequest
{
    /**
     * D-102: the route group is `tables.order` (a waiter passes it), so the payment side is
     * checked here, before validation (role before validation, as everywhere else).
     */
    public function authorize(): bool
    {
        return Gate::allows('tables.serve');
    }

    protected function checks(): array
    {
        $other = $this->text('customer_id') === CheckoutInput::OTHER ? $this->text('customer_other') : null;

        return [
            'client_id' => preg_match(TabKeys::FORMAT, $this->text('client_id')) === 1 ? null : TabKeys::INVALID,
            'customer_other' => $other === null || (mb_strlen($other) >= 2 && mb_strlen($other) <= 120)
                ? null : 'Type the customer name (2 to 120 characters).',
        ];
    }

    public function settlement(bool $isManager): SettleInput
    {
        $payments = [];
        $list = $this->input('payments');
        foreach (is_array($list) ? $list : [] as $payment) {
            if (! is_array($payment)) {
                continue;
            }
            $amount = trim(self::scalar($payment['amount'] ?? null));
            if ($amount === '' || ! is_numeric($amount) || (float) $amount <= 0) {
                continue;
            }
            $payments[] = [
                'method' => self::scalar($payment['method'] ?? null),
                'amount' => $amount,
                'reference' => mb_substr(trim(self::scalar($payment['reference'] ?? null)), 0, 60),
            ];
        }
        $discount = null;
        if ($isManager && $this->has('discount')) {
            $value = $this->text('discount');
            $discount = $value !== '' && is_numeric($value) ? $value : '0';
        }
        $customer = $this->text('customer_id');

        return new SettleInput(
            clientId: $this->text('client_id'),
            payments: $payments,
            discount: $discount,
            customerId: $customer === CheckoutInput::OTHER ? 0 : (int) $customer,
            customerOther: $customer === CheckoutInput::OTHER ? $this->text('customer_other') : null,
            overrideLimit: ! empty($this->input('override_limit')),
        );
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (is_bool($value) ? ($value ? '1' : '') : (string) $value) : '';
    }
}
