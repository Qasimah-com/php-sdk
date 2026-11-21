<?php

declare(strict_types=1);

namespace Qasimha\Model;

use Qasimha\Exception\ApiException;
use Qasimha\Util\Arr;

class WebhookEndpoint
{
    /**
     * @param list<string> $events
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $url,
        public readonly ?string $description,
        public readonly array $events,
        public readonly ?bool $isActive,
        public readonly ?string $secretHint,
        public readonly ?string $previousSecretExpiresAt,
        public readonly ?string $createdAt,
        public readonly ?string $updatedAt,
        public readonly array $raw,
        public readonly ?string $requestId = null,
        public readonly bool $replayed = false,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        $id = Arr::string($data, 'id');
        if ($id === null || $id === '') {
            throw new ApiException('The webhook endpoint response carries no id', null, null, $requestId);
        }
        $events = [];
        foreach (is_array($data['events'] ?? null) ? $data['events'] : [] as $event) {
            if (is_string($event)) {
                $events[] = $event;
            }
        }

        return new self(
            $id,
            Arr::string($data, 'url'),
            Arr::string($data, 'description'),
            $events,
            Arr::bool($data, 'isActive'),
            Arr::string($data, 'secretHint'),
            Arr::string($data, 'previousSecretExpiresAt'),
            Arr::string($data, 'createdAt'),
            Arr::string($data, 'updatedAt'),
            $data,
            $requestId,
            $replayed
        );
    }
}
