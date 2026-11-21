<?php

declare(strict_types=1);

namespace Qasimha\Request;

final class CreateWebhookEndpointRequest
{
    /** @param array<string, mixed> $body */
    private function __construct(public readonly array $body)
    {
    }

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $validator = new Validator();

        $url = WebhookEndpointFields::url($input, $validator, true);
        $description = WebhookEndpointFields::description($input, $validator);
        $events = WebhookEndpointFields::events($input, $validator);
        $validator->throwIfErrors();

        $body = ['url' => $url];
        if ($description !== null) {
            $body['description'] = $description;
        }
        if ($events !== null) {
            $body['events'] = $events;
        }

        return new self($body);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->body;
    }
}
