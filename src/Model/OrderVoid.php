<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class OrderVoid
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $id,
        public readonly ?float $amount,
        public readonly ?string $currencyCode,
        public readonly ?string $reason,
        public readonly ?string $providerCancelId,
        public readonly ?string $createdAt,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'id'),
            Arr::float($data, 'amount'),
            Arr::string($data, 'currencyCode'),
            Arr::string($data, 'reason'),
            Arr::string($data, 'providerCancelId'),
            Arr::string($data, 'createdAt'),
            $data
        );
    }
}
