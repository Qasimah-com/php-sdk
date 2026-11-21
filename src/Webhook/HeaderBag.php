<?php

declare(strict_types=1);

namespace Qasimha\Webhook;

final class HeaderBag
{
    public const SIGNATURE = 'x-qasimha-signature';
    public const TIMESTAMP = 'x-qasimha-timestamp';
    public const EVENT_ID = 'x-qasimha-event-id';
    public const EVENT = 'x-qasimha-event';
    public const DELIVERY_ATTEMPT = 'x-qasimha-delivery-attempt';

    private const ALIASES = [
        'signature' => self::SIGNATURE,
        'timestamp' => self::TIMESTAMP,
    ];

    /** @param array<string, string> $headers */
    private function __construct(private readonly array $headers)
    {
    }

    /**
     * Accepts framework header maps (lower- or mixed-case, string or list values) and $_SERVER
     * (HTTP_X_QASIMHA_SIGNATURE), plus the short form ['signature' => …, 'timestamp' => …].
     *
     * @param array<string, string|list<string>|null> $headers
     */
    public static function fromArray(array $headers): self
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower(str_replace('_', '-', $name));
            if (str_starts_with($key, 'http-')) {
                $key = substr($key, 5);
            }
            $key = self::ALIASES[$key] ?? $key;
            if (is_array($value)) {
                $value = $value[0] ?? null;
            }
            if (is_string($value)) {
                $normalized[$key] = $value;
            }
        }

        return new self($normalized);
    }

    public function get(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
