<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class Plan
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?int $instalments,
        public readonly ?string $frequency,
        public readonly ?float $instalmentAmount,
        public readonly ?float $firstInstalmentAmount,
        public readonly ?float $lastInstalmentAmount,
        public readonly ?float $feesIncludingVat,
        public readonly ?float $totalPayable,
        public readonly ?bool $shariaCompliant,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::int($data, 'instalments'),
            Arr::string($data, 'frequency'),
            Arr::float($data, 'instalmentAmount'),
            Arr::float($data, 'firstInstalmentAmount'),
            Arr::float($data, 'lastInstalmentAmount'),
            Arr::float($data, 'feesIncludingVat'),
            Arr::float($data, 'totalPayable'),
            Arr::bool($data, 'shariaCompliant'),
            $data
        );
    }
}
