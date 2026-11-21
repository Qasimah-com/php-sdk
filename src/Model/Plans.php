<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class Plans
{
    /**
     * @param list<Plan> $plans
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly ?string $merchantName,
        public readonly ?string $currency,
        public readonly ?float $minAmount,
        public readonly ?float $maxAmount,
        public readonly array $plans,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            Arr::string($data, 'merchantName'),
            Arr::string($data, 'currency'),
            Arr::float($data, 'minAmount'),
            Arr::float($data, 'maxAmount'),
            array_map(Plan::fromArray(...), Arr::listOfArrays($data, 'plans')),
            $data,
            $requestId,
            $replayed
        );
    }
}
