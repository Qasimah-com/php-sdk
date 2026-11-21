<?php

declare(strict_types=1);

namespace Qasimha\Http;

final class TransportResponse
{
    /** @param array<string, list<string>> $headers lower-cased header names */
    public function __construct(
        public readonly int $statusCode,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /**
     * @param array<array-key, string|array<string>> $headers
     * @return array<string, list<string>>
     */
    public static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            foreach (is_array($value) ? $value : [$value] as $item) {
                $normalized[$key][] = $item;
            }
        }

        return $normalized;
    }
}
