<?php

declare(strict_types=1);

namespace Qasimha\Http;

use Qasimha\Exception\ApiException;
use Qasimha\Util\Arr;

final class ApiResponse
{
    /**
     * @param array<string, mixed>|null $envelope
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly ?array $envelope,
        public readonly array $headers,
        public readonly string $body,
        public readonly ?string $requestId,
        public readonly bool $replayed,
        public readonly int $attempt,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    public function code(): ?string
    {
        return $this->envelope === null ? null : Arr::string($this->envelope, 'code');
    }

    public function data(): mixed
    {
        return $this->envelope['data'] ?? null;
    }

    /** @return array<string, mixed> */
    public function dataArray(): array
    {
        $data = $this->data();
        if (!is_array($data)) {
            throw new ApiException(
                'The API answered without the expected data object',
                $this->code(),
                $this->statusCode,
                $this->requestId,
                [],
                $this->envelope
            );
        }

        return Arr::assoc($data);
    }
}
