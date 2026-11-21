<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Util\Arr;

final class CaptureResult
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $id,
        public readonly ?string $status,
        public readonly ?string $confirmedAt,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            Arr::string($data, 'id'),
            OrderStatus::normalize(Arr::mixed($data, 'status')),
            Arr::string($data, 'confirmedAt'),
            $data,
            $requestId,
            $replayed
        );
    }
}
