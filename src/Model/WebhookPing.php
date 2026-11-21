<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Util\Arr;

final class WebhookPing
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $eventId,
        public readonly ?string $endpointId,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        return new self(
            Arr::string($data, 'eventId'),
            Arr::string($data, 'endpointId'),
            $data,
            $requestId,
            $replayed
        );
    }
}
