<?php

namespace App\Http\Requests\Sales;

use App\Http\Requests\Concerns\LegacyFirstError;
use App\Support\Sales\CheckoutInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Legacy pos_controller.php `pos_checkout` (:86-154): the controller-level
 * checks, in the legacy order, one message at a time. The idempotency key
 * replaces the session form token (P-027); the business checks run in
 * CreateSale, in the legacy create_sale order.
 *
 * Fields: client_id, items[] {product_id, unit_id, quantity},
 * payments[] {method, amount, reference}, discount, customer_id
 * (an id, or "__other__" with customer_other), override_limit.
 */
class CheckoutRequest extends FormRequest
{
    use LegacyFirstError;

    public function authorize(): bool
    {
        return true; // role: route middleware `can:pos.sell`
    }

    protected function checks(): array
    {
        $paymentError = null;
        foreach ($this->list('payments') as $payment) {
            $amount = trim(self::scalar($payment['amount'] ?? null));
            if ($amount !== '' && (! is_numeric($amount) || (float) $amount < 0)) {
                $paymentError = 'A payment amount is not valid.';
                break;
            }
        }
        $discount = $this->text('discount');
        $other = $this->text('customer_id') === CheckoutInput::OTHER ? $this->text('customer_other') : null;

        return [
            'client_id' => preg_match(CheckoutInput::KEY_FORMAT, $this->text('client_id')) === 1
                ? null : 'Invalid idempotency key (this action cannot be accepted).',
            'payments' => $paymentError,
            'discount' => $discount === '' || is_numeric($discount) ? null : 'The discount is not a valid number.',
            'customer_other' => $other === null || (mb_strlen($other) >= 2 && mb_strlen($other) <= 120)
                ? null : 'Type the customer name (2 to 120 characters).',
        ];
    }

    /** The cart as legacy reads it (product_id/unit_id cast to int, quantity a whole number or 0). */
    public function checkout(): CheckoutInput
    {
        $items = [];
        foreach ($this->list('items') as $line) {
            $quantity = trim(self::scalar($line['quantity'] ?? null));
            $items[] = [
                'product_id' => (int) self::scalar($line['product_id'] ?? null),
                'unit_id' => (int) self::scalar($line['unit_id'] ?? null),
                'quantity' => ctype_digit($quantity) ? (int) $quantity : 0,
            ];
        }
        $payments = [];
        foreach ($this->list('payments') as $payment) {
            $amount = trim(self::scalar($payment['amount'] ?? null));
            if ($amount === '') {
                continue;
            }
            $payments[] = [
                'method' => self::scalar($payment['method'] ?? null),
                'amount' => $amount,
                'reference' => mb_substr(trim(self::scalar($payment['reference'] ?? null)), 0, 60),
            ];
        }
        $discount = $this->text('discount');
        $customer = $this->text('customer_id');
        $override = $this->input('override_limit');

        return new CheckoutInput(
            clientId: $this->text('client_id'),
            items: $items,
            payments: $payments,
            discount: $discount === '' ? '0' : $discount,
            customerId: $customer === CheckoutInput::OTHER ? 0 : (int) $customer,
            customerOther: $customer === CheckoutInput::OTHER ? $this->text('customer_other') : null,
            overrideLimit: ! empty($override),
        );
    }

    /** @return list<array<string, mixed>> */
    private function list(string $key): array
    {
        $value = $this->input($key);

        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (is_bool($value) ? ($value ? '1' : '') : (string) $value) : '';
    }
}
