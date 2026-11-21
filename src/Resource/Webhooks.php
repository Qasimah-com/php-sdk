<?php

declare(strict_types=1);

namespace Qasimha\Resource;

use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\ValidationException;
use Qasimha\Model\WebhookEvent;
use Qasimha\Util\Arr;
use Qasimha\Util\Json;
use Qasimha\Webhook\HeaderBag;
use Qasimha\Webhook\SignatureVerifier;

final class Webhooks
{
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    public function __construct(private readonly ?string $defaultSecret)
    {
    }

    /**
     * @param string $rawBody the request body exactly as received, never re-serialised
     * @param array<string, string|list<string>|null> $headers request headers,
     *        or ['signature' => …, 'timestamp' => …]
     * @param array{tolerance?: int, now?: int} $options
     */
    public function constructEvent(
        string $rawBody,
        array $headers,
        ?string $secret = null,
        array $options = []
    ): WebhookEvent {
        $bag = HeaderBag::fromArray($headers);
        $this->verifySignature($rawBody, $bag->get(HeaderBag::SIGNATURE), $secret, [
            'timestampHeader' => $bag->get(HeaderBag::TIMESTAMP),
            'tolerance' => $options['tolerance'] ?? self::DEFAULT_TOLERANCE_SECONDS,
            'now' => $options['now'] ?? time(),
        ]);

        $payload = Json::decodeObject($rawBody);
        if ($payload === null) {
            throw ValidationException::forField('body', 'must be a JSON object');
        }

        return WebhookEvent::fromArray(
            Arr::assoc($payload),
            $bag->get(HeaderBag::EVENT_ID),
            $bag->get(HeaderBag::EVENT),
            $bag->get(HeaderBag::DELIVERY_ATTEMPT)
        );
    }

    /** @param array{timestampHeader?: string|null, tolerance?: int, now?: int} $options */
    public function verifySignature(
        string $rawBody,
        ?string $signatureHeader,
        ?string $secret = null,
        array $options = []
    ): void {
        $secret ??= $this->defaultSecret;
        if ($secret === null || $secret === '') {
            throw new ConfigurationException(
                'A webhook secret is required: pass it here or set webhookSecret on the client'
            );
        }
        $tolerance = $options['tolerance'] ?? self::DEFAULT_TOLERANCE_SECONDS;
        if ($tolerance < 0) {
            throw new ConfigurationException('tolerance must be zero or more seconds');
        }

        SignatureVerifier::verify(
            $rawBody,
            $signatureHeader,
            $options['timestampHeader'] ?? null,
            $secret,
            $tolerance,
            $options['now'] ?? time()
        );
    }
}
