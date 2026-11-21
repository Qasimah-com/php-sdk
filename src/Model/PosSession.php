<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Exception\ApiException;
use Qasimha\Util\Arr;

final class PosSession
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $orderId,
        public readonly ?string $checkoutUrl,
        public readonly ?string $providerSessionId,
        public readonly ?string $status,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        $orderId = Arr::string($data, 'installmentId') ?? Arr::string($data, 'orderId');
        if ($orderId === null || $orderId === '') {
            throw new ApiException('The POS session response carries no order id', null, null, $requestId);
        }

        return new self(
            $orderId,
            Arr::string($data, 'checkoutUrl') ?? Arr::string($data, 'paymentUrl'),
            Arr::string($data, 'providerSessionId'),
            Arr::string($data, 'status'),
            $data,
            $requestId,
            $replayed
        );
    }
}
