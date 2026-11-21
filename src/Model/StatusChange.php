<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Util\Arr;

final class StatusChange
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $fromStatus,
        public readonly ?string $toStatus,
        public readonly ?string $trigger,
        public readonly ?string $metadata,
        public readonly ?string $createdAt,
        public readonly array $raw,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            OrderStatus::normalize(Arr::mixed($data, 'fromStatus')),
            OrderStatus::normalize(Arr::mixed($data, 'toStatus')),
            Arr::string($data, 'trigger'),
            Arr::string($data, 'metadata'),
            Arr::string($data, 'createdAt'),
            $data
        );
    }
}
