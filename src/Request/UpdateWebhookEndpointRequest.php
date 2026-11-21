<?php

declare(strict_types=1);

namespace Qasimha\Request;

final class UpdateWebhookEndpointRequest
{
    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();

        $url = WebhookEndpointFields::url($input, $validator, false);
        $description = WebhookEndpointFields::description($input, $validator);
        $events = WebhookEndpointFields::events($input, $validator);
        $isActive = $input['isActive'] ?? null;
        if ($isActive !== null && !is_bool($isActive)) {
            $validator->error('IsActive', 'must be true or false');
        }
        $validator->throwIfErrors();

        $body = [];
        if ($url !== null) {
            $body['url'] = $url;
        }
        if ($description !== null) {
            $body['description'] = $description;
        }
        if ($events !== null) {
            $body['events'] = $events;
        }
        if (is_bool($isActive)) {
            $body['isActive'] = $isActive;
        }

        return new self($body);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }
}
