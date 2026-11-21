<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class Settlement
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $id,
        public readonly ?string $providerSettlementId,
        public readonly ?float $amount,
        public readonly ?string $currencyCode,
        public readonly ?string $settledAt,
        public readonly ?string $status,
        public readonly ?int $orderCount,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'id') ?? '',
            Arr::string($data, 'providerSettlementId'),
            Arr::float($data, 'amount'),
            Arr::string($data, 'currencyCode'),
            Arr::string($data, 'settledAt'),
            Arr::string($data, 'status'),
            Arr::int($data, 'orderCount'),
            $data
        );
    }
}
