<?php

declare(strict_types=1);

namespace Qasimha\Model;

use JsonSerializable;
use LogicException;
use Qasimha\Exception\ApiException;
use Qasimha\Util\Arr;

/**
 * The answer to create() and rotateSecret(): the endpoint plus its signing secret, which the API
 * returns once. Read $secret and hand it to a secrets manager; it is masked in var_dump and
 * json_encode, absent from $raw, and the object refuses to be serialised.
 */
final class WebhookEndpointWithSecret extends WebhookEndpoint implements JsonSerializable
{
    public function __construct(WebhookEndpoint $endpoint, public readonly string $secret)
    {
        parent::__construct(
            $endpoint->id,
            $endpoint->url,
            $endpoint->description,
            $endpoint->events,
            $endpoint->isActive,
            $endpoint->secretHint,
            $endpoint->previousSecretExpiresAt,
            $endpoint->createdAt,
            $endpoint->updatedAt,
            $endpoint->raw,
            $endpoint->requestId,
            $endpoint->replayed
        );
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, ?string $requestId = null, bool $replayed = false): self
    {
        $secret = Arr::string($data, 'secret');
        if ($secret === null || $secret === '') {
            throw new ApiException('The webhook endpoint response carries no secret', null, null, $requestId);
        }
        unset($data['secret']);

        return new self(parent::fromArray($data, $requestId, $replayed), $secret);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['secret' => '***'] + get_object_vars($this);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException(
            'Qasimha\Model\WebhookEndpointWithSecret holds the signing secret and cannot be serialised; '
            . 'store ->secret in a secrets manager instead'
        );
    }
}
