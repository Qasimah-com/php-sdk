<?php

declare(strict_types=1);

namespace Qasimha\Tests\Support;

final class RecordedRequest
{
    /** @param array<string, list<string>> $headers */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        $decoded = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Request body is not a JSON object');
        }
        $result = [];
        foreach ($decoded as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    public function path(): string
    {
        return (string) parse_url($this->url, PHP_URL_PATH);
    }

    /** @return array<string, string> */
    public function query(): array
    {
        $query = [];
        parse_str((string) parse_url($this->url, PHP_URL_QUERY), $parsed);
        foreach ($parsed as $key => $value) {
            $query[(string) $key] = is_string($value) ? $value : '';
        }

        return $query;
    }
}
