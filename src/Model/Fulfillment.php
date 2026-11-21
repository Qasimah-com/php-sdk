<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class Fulfillment
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $id,
        public readonly ?float $amount,
        public readonly ?string $currencyCode,
        public readonly ?string $shippingCompany,
        public readonly ?string $trackingNumber,
        public readonly ?string $trackingUrl,
        public readonly ?string $providerCaptureId,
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
            Arr::string($data, 'shippingCompany'),
            Arr::string($data, 'trackingNumber'),
            Arr::string($data, 'trackingUrl'),
            Arr::string($data, 'providerCaptureId'),
            Arr::string($data, 'createdAt'),
            $data
        );
    }
}
