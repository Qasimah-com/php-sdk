<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class Reversal
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $id,
        public readonly ?float $amount,
        public readonly ?string $currencyCode,
        public readonly ?string $comment,
        public readonly ?string $fulfillmentId,
        public readonly ?string $providerRefundId,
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
            Arr::string($data, 'comment'),
            Arr::string($data, 'fulfillmentId'),
            Arr::string($data, 'providerRefundId'),
            Arr::string($data, 'createdAt'),
            $data
        );
    }
}
