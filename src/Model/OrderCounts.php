<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class OrderCounts
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly int $all,
        public readonly int $approved,
        public readonly int $authorised,
        public readonly int $captured,
        public readonly int $refunded,
        public readonly int $cancelled,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            Arr::int($data, 'all') ?? 0,
            Arr::int($data, 'approved') ?? 0,
            Arr::int($data, 'authorised') ?? Arr::int($data, 'authorized') ?? 0,
            Arr::int($data, 'captured') ?? 0,
            Arr::int($data, 'refunded') ?? 0,
            Arr::int($data, 'cancelled') ?? Arr::int($data, 'canceled') ?? 0,
            $data,
            $requestId,
            $replayed
        );
    }
}
