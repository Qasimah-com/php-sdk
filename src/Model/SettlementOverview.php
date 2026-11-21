<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class SettlementOverview
{
    /**
     * @param array<string, mixed>|null $lastSettlement
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly ?float $totalSettled,
        public readonly ?int $count,
        public readonly ?array $lastSettlement,
        public readonly ?string $settlementCycle,
        public readonly ?string $settlementModel,
        public readonly ?float $minimumSettlementAmount,
        public readonly ?float $remainingForNextSettlement,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            Arr::float($data, 'totalSettled'),
            Arr::int($data, 'count'),
            Arr::array($data, 'lastSettlement'),
            Arr::string($data, 'settlementCycle'),
            Arr::string($data, 'settlementModel'),
            Arr::float($data, 'minimumSettlementAmount'),
            Arr::float($data, 'remainingForNextSettlement'),
            $data,
            $requestId,
            $replayed
        );
    }
}
