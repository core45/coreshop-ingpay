<?php

declare(strict_types=1);

namespace Core45\IngPay\DTO;

use Core45\IngPay\Enums\IngPayStatus;

/**
 * The subset of an ING Pay transaction this package acts on.
 */
final readonly class IngPayTransaction
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public ?IngPayStatus $status,
        public ?string $redirectUrl,
        public ?string $orderReference,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromResponse(array $payload): self
    {
        $transaction = $payload['transaction'] ?? $payload;

        // The spec nests the action inside `transaction`; BitBag's client reads a
        // top-level `action`. One of the two is stale and which one production sends is
        // unconfirmed, so read both rather than betting on either.
        $redirectUrl = $transaction['action']['url']
            ?? $payload['action']['url']
            ?? null;

        return new self(
            id: (string) ($transaction['id'] ?? ''),
            status: IngPayStatus::tryFrom((string) ($transaction['status'] ?? '')),
            redirectUrl: is_string($redirectUrl) ? $redirectUrl : null,
            orderReference: isset($transaction['orderId']) ? (string) $transaction['orderId'] : null,
            raw: $payload,
        );
    }
}
