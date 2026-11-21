<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Exception\ApiException;
use Qasimha\Util\Arr;

final class CheckoutLink
{
    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $url,
        public readonly ?string $channel,
        public readonly ?float $amount,
        public readonly ?string $currency,
        public readonly ?string $phone,
        public readonly ?string $language,
        public readonly ?string $orderReferenceId,
        public readonly ?string $ejarContractNumber,
        public readonly array $items,
        public readonly ?string $status,
        public readonly ?string $decisionStatus,
        public readonly ?string $expiresAt,
        public readonly ?string $createdAt,
        public readonly ?bool $completed,
        public readonly ?bool $declined,
        public readonly ?bool $waiting,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        $id = Arr::string($data, 'id') ?? Arr::string($data, 'orderId') ?? Arr::string($data, 'installmentId');
        if ($id === null || $id === '') {
            throw new ApiException('The checkout link response carries no id', null, null, $requestId);
        }

        return new self(
            $id,
            Arr::string($data, 'url') ?? Arr::string($data, 'paymentUrl'),
            Arr::string($data, 'channel'),
            Arr::float($data, 'amount'),
            Arr::string($data, 'currency') ?? Arr::string($data, 'currencyCode'),
            Arr::string($data, 'phone'),
            Arr::string($data, 'language'),
            Arr::string($data, 'orderReferenceId'),
            Arr::string($data, 'ejarContractNumber'),
            Arr::listOfArrays($data, 'items'),
            Arr::string($data, 'status'),
            Arr::string($data, 'decisionStatus'),
            Arr::string($data, 'expiresAt'),
            Arr::string($data, 'createdAt'),
            Arr::bool($data, 'completed'),
            Arr::bool($data, 'declined'),
            Arr::bool($data, 'waiting'),
            $data,
            $requestId,
            $replayed
        );
    }
}
