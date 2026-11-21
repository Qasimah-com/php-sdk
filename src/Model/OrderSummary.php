<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Model\Enum\OrderChannel;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Util\Arr;

final class OrderSummary
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $id,
        public readonly ?string $orderReferenceId,
        public readonly ?string $status,
        public readonly ?string $policyCode,
        public readonly ?string $policyType,
        public readonly ?float $totalAmount,
        public readonly ?string $currencyCode,
        public readonly ?string $createdAt,
        public readonly ?string $customerId,
        public readonly ?string $customerName,
        public readonly ?string $customerEmail,
        public readonly ?string $customerPhone,
        public readonly ?int $instalments,
        public readonly ?string $channel,
        public readonly ?float $capturedAmount,
        public readonly ?float $refundedAmount,
        public readonly ?string $ejarContractNumber,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'id') ?? '',
            Arr::string($data, 'orderReferenceId'),
            OrderStatus::normalize(Arr::mixed($data, 'status')),
            Arr::string($data, 'policyCode'),
            Arr::string($data, 'policyType'),
            Arr::float($data, 'totalAmount'),
            Arr::string($data, 'currencyCode'),
            Arr::string($data, 'createdAt'),
            Arr::string($data, 'customerId'),
            Arr::string($data, 'customerName'),
            Arr::string($data, 'customerEmail'),
            Arr::string($data, 'customerPhone'),
            Arr::int($data, 'instalments'),
            OrderChannel::normalize(Arr::mixed($data, 'channel')),
            Arr::float($data, 'capturedAmount'),
            Arr::float($data, 'refundedAmount'),
            Arr::string($data, 'ejarContractNumber'),
            $data
        );
    }
}
