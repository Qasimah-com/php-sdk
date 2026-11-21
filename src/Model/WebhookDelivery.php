<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class WebhookDelivery
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $id,
        public readonly ?string $eventId,
        public readonly ?string $eventType,
        public readonly ?string $orderId,
        public readonly ?string $orderReferenceId,
        public readonly ?string $status,
        public readonly ?int $attempts,
        public readonly ?int $maxAttempts,
        public readonly ?string $nextAttemptAt,
        public readonly ?string $lastAttemptAt,
        public readonly ?int $lastStatusCode,
        public readonly ?string $lastError,
        public readonly ?string $responseSnippet,
        public readonly ?int $durationMs,
        public readonly ?string $succeededAt,
        public readonly ?string $replayOfId,
        public readonly ?string $createdAt,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            Arr::string($data, 'id') ?? '',
            Arr::string($data, 'eventId'),
            Arr::string($data, 'eventType'),
            Arr::string($data, 'orderId'),
            Arr::string($data, 'orderReferenceId'),
            Arr::string($data, 'status'),
            Arr::int($data, 'attempts'),
            Arr::int($data, 'maxAttempts'),
            Arr::string($data, 'nextAttemptAt'),
            Arr::string($data, 'lastAttemptAt'),
            Arr::int($data, 'lastStatusCode'),
            Arr::string($data, 'lastError'),
            Arr::string($data, 'responseSnippet'),
            Arr::int($data, 'durationMs'),
            Arr::string($data, 'succeededAt'),
            Arr::string($data, 'replayOfId'),
            Arr::string($data, 'createdAt'),
            $data,
            $requestId,
            $replayed
        );
    }
}
