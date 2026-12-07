<?php

namespace App\Support\Sales;

/**
 * One POS checkout, read like legacy pos_checkout (CheckoutRequest) and
 * passed to CreateSale. The hash identifies the request behind an
 * idempotency key: the same key with another cart is refused (P-027).
 */
final readonly class CheckoutInput
{
    /** The "Other / New customer…" choice of the legacy customer dropdown. */
    public const OTHER = '__other__';

    /** The offline queue key format (sync_service.php:114), shared with B10. */
    public const KEY_FORMAT = '/^[A-Za-z0-9._-]{8,64}$/';

    /**
     * @param  list<array{product_id: int, unit_id: int, quantity: int}>  $items
     * @param  list<array{method: string, amount: string, reference: string}>  $payments
     */
    public function __construct(
        public ?string $clientId, // null: the caller already claimed the key (offline sync, P-047)
        public array $items,
        public array $payments,
        public string $discount,
        public int $customerId,
        public ?string $customerOther,
        public bool $overrideLimit,
    ) {}

    /** @return array<string, mixed> the request without the key, as stored in sync_log.payload */
    public function request(): array
    {
        return [
            'items' => $this->items,
            'payments' => $this->payments,
            'discount' => $this->discount,
            'customer_id' => $this->customerId,
            'customer_other' => $this->customerOther,
            'override_limit' => $this->overrideLimit,
        ];
    }

    public function hash(): string
    {
        return hash('sha256', (string) json_encode($this->request(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
