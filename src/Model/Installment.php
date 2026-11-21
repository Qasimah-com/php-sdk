<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Model\Enum\InstallmentItemStatus;
use Qasimha\Util\Arr;

final class Installment
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?int $sequence,
        public readonly ?string $dueDate,
        public readonly ?float $amount,
        public readonly ?float $principal,
        public readonly ?float $profit,
        public readonly ?string $status,
        public readonly ?float $paidAmount,
        public readonly ?string $paidAt,
        public readonly ?string $providerRef,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::int($data, 'sequence'),
            Arr::string($data, 'dueDate'),
            Arr::float($data, 'amount'),
            Arr::float($data, 'principal'),
            Arr::float($data, 'profit'),
            InstallmentItemStatus::normalize(Arr::mixed($data, 'status')),
            Arr::float($data, 'paidAmount'),
            Arr::string($data, 'paidAt'),
            Arr::string($data, 'providerRef'),
            $data
        );
    }
}
