<?php

namespace App\Support\Tables;

/**
 * One table settlement as the legacy controller reads it
 * (table_controller.php table_settle, :277-331): payments with an amount
 * greater than 0, the manager discount (null for a non-manager: the stored
 * discount is kept, P-035 T3), the customer (an id, or a typed "Other" name)
 * and the manager's credit-limit override.
 */
final readonly class SettleInput
{
    /** @param  list<array{method: string, amount: string, reference: string}>  $payments */
    public function __construct(
        public ?string $clientId, // null: the caller already claimed the key (offline sync, P-047)
        public array $payments,
        public ?string $discount,
        public int $customerId,
        public ?string $customerOther,
        public bool $overrideLimit,
    ) {}

    /** @return array<string, mixed> what the idempotency hash covers */
    public function request(int $sessionId): array
    {
        return ['session_id' => $sessionId, 'payments' => $this->payments, 'discount' => $this->discount,
            'customer_id' => $this->customerId, 'customer_other' => $this->customerOther, 'override_limit' => $this->overrideLimit];
    }
}
