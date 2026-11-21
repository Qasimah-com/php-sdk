<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class OrderItem
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $referenceId,
        public readonly ?string $name,
        public readonly ?string $type,
        public readonly ?string $sku,
        public readonly ?int $quantity,
        public readonly ?float $unitPrice,
        public readonly ?float $totalAmount,
        public readonly ?float $taxAmount,
        public readonly ?float $discountAmount,
        public readonly ?string $imageUrl,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'referenceId'),
            Arr::string($data, 'name'),
            Arr::string($data, 'type'),
            Arr::string($data, 'sku'),
            Arr::int($data, 'quantity'),
            Arr::float($data, 'unitPrice'),
            Arr::float($data, 'totalAmount'),
            Arr::float($data, 'taxAmount'),
            Arr::float($data, 'discountAmount'),
            Arr::string($data, 'imageUrl'),
            $data
        );
    }
}
