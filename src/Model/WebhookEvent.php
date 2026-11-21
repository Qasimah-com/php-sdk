<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class WebhookEvent
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $type,
        public readonly ?string $orderId,
        public readonly ?string $orderReferenceId,
        public readonly ?string $status,
        public readonly ?float $amount,
        public readonly ?string $currency,
        public readonly ?string $occurredAt,
        public readonly ?int $deliveryAttempt,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public static function fromArray(
        array $payload,
        ?string $headerEventId = null,
        ?string $headerEventType = null,
        ?string $headerDeliveryAttempt = null
    ): self {
        $order = Arr::array(Arr::array($payload, 'data') ?? [], 'order') ?? [];
        $attempt = $headerDeliveryAttempt !== null && ctype_digit($headerDeliveryAttempt)
            ? (int) $headerDeliveryAttempt
            : null;

        return new self(
            Arr::string($payload, 'id') ?? Arr::string($payload, 'eventId') ?? $headerEventId,
            Arr::string($payload, 'type') ?? Arr::string($payload, 'eventType') ?? $headerEventType,
            Arr::string($payload, 'orderId') ?? Arr::string($order, 'id'),
            Arr::string($payload, 'orderReferenceId') ?? Arr::string($order, 'orderReferenceId'),
            Arr::string($payload, 'status') ?? Arr::string($order, 'status'),
            Arr::float($payload, 'amount') ?? Arr::float($order, 'totalAmount'),
            Arr::string($payload, 'currency') ?? Arr::string($order, 'currencyCode'),
            Arr::string($payload, 'occurredAt') ?? Arr::string($payload, 'createdAt'),
            $attempt,
            $payload
        );
    }
}
