<?php

declare(strict_types=1);

namespace Qasimha\Http;

use Qasimha\Config;
use Qasimha\Exception\ApiException;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\ConnectionException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Util\Arr;
use Qasimha\Util\Json;
use Qasimha\Util\Uuid;

final class RequestExecutor
{
    private const RETRYABLE_STATUSES = [429, 502, 503, 504];
    private const IDEMPOTENT_METHODS = ['GET', 'PUT', 'DELETE'];

    public function __construct(private readonly Config $config)
    {
    }

    public function config(): Config
    {
        return $this->config;
    }

    /**
     * @param non-empty-string $method
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null $body
     * @param array{idempotencyKey?: string|false, accept?: string, raw?: bool, publicKey?: string} $options
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        array $options = []
    ): ApiResponse {
        $url = $this->config->baseUrl . '/api/v1' . $path . self::queryString($query);
        $idempotencyKey = $method === 'POST' ? self::idempotencyKey($options['idempotencyKey'] ?? null) : null;
        $raw = $options['raw'] ?? false;

        $publicKey = $options['publicKey'] ?? null;
        $headers = [
            ...($publicKey === null ? ['X-Api-Key' => $this->config->apiKey()] : ['X-Public-Key' => $publicKey]),
            'Accept' => $options['accept'] ?? 'application/json',
            'Accept-Language' => $this->config->language,
            'User-Agent' => $this->config->userAgent(),
            'X-Correlation-Id' => Uuid::v4(),
        ];
        $encodedBody = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json; charset=utf-8';
            $encodedBody = Json::encode($body);
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $retryable = in_array($method, self::IDEMPOTENT_METHODS, true) || $idempotencyKey !== null;
        $maxAttempts = $retryable ? $this->config->maxRetries + 1 : 1;
        $transportRequest = new TransportRequest($method, $url, $headers, $encodedBody, $this->config->timeoutMs);
        $attempt = 0;

        while (true) {
            $attempt++;
            $started = hrtime(true);
            try {
                $response = $this->config->transport->send($transportRequest);
            } catch (ConnectionException $exception) {
                $this->log('warn', 'request failed to reach the API', [
                    'method' => $method,
                    'path' => $path,
                    'status' => null,
                    'durationMs' => self::elapsedMs($started),
                    'requestId' => null,
                    'attempt' => $attempt,
                    'code' => null,
                    'error' => $exception->getMessage(),
                ]);
                if ($attempt >= $maxAttempts) {
                    throw $exception;
                }
                $this->config->sleep(Backoff::delayMs($attempt));
                continue;
            }

            $status = $response->statusCode;
            $success = $status >= 200 && $status < 300;
            $envelope = ($raw && $success) ? null : Json::decodeObject($response->body);
            $requestId = ($envelope === null ? null : Arr::string($envelope, 'uuid'))
                ?? $response->header('X-Request-Id');
            $code = $envelope === null ? null : Arr::string($envelope, 'code');
            $replayed = strtolower((string) $response->header('Idempotent-Replay')) === 'true';

            $this->log($success ? 'info' : 'warn', 'request completed', [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'durationMs' => self::elapsedMs($started),
                'requestId' => $requestId,
                'attempt' => $attempt,
                'code' => $code,
                'replayed' => $replayed,
            ]);

            if ($success) {
                if ($raw) {
                    return new ApiResponse(
                        $status,
                        null,
                        $response->headers,
                        $response->body,
                        $requestId,
                        $replayed,
                        $attempt
                    );
                }
                if ($envelope === null) {
                    throw new ApiException('The API answered with a body that is not JSON', null, $status, $requestId);
                }
                if (Arr::bool($envelope, 'success') === false) {
                    throw ErrorMapper::map($response, $envelope, $requestId, $attempt);
                }

                return new ApiResponse(
                    $status,
                    $envelope,
                    $response->headers,
                    $response->body,
                    $requestId,
                    $replayed,
                    $attempt
                );
            }

            $exception = ErrorMapper::map($response, $envelope, $requestId, $attempt);
            if ($attempt < $maxAttempts && self::isRetryable($status, $code)) {
                $delay = Backoff::delayMs($attempt, $status === 429 ? $response->header('Retry-After') : null);
                $this->log('warn', 'retrying request', [
                    'method' => $method,
                    'path' => $path,
                    'status' => $status,
                    'requestId' => $requestId,
                    'attempt' => $attempt,
                    'code' => $code,
                    'delayMs' => $delay,
                ]);
                $this->config->sleep($delay);
                continue;
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $fields */
    public function log(string $level, string $message, array $fields): void
    {
        $this->config->log($level, $message, $fields);
    }

    private static function isRetryable(int $status, ?string $code): bool
    {
        return in_array($status, self::RETRYABLE_STATUSES, true)
            || ($status === 409 && $code === ErrorMapper::REQUEST_IN_PROGRESS);
    }

    private static function idempotencyKey(string|false|null $option): ?string
    {
        if ($option === false) {
            return null;
        }
        if ($option === null) {
            return Uuid::v4();
        }
        if (trim($option) === '' || preg_match('/[^\x21-\x7E]/', $option) === 1) {
            throw new ConfigurationException('idempotencyKey must be a non-empty printable ASCII string');
        }

        return $option;
    }

    /** @param array<string, scalar|null> $query */
    private static function queryString(array $query): string
    {
        $present = array_filter($query, static fn ($value): bool => $value !== null);
        if ($present === []) {
            return '';
        }

        return '?' . http_build_query($present, '', '&', PHP_QUERY_RFC3986);
    }

    private static function elapsedMs(int|float $startedNs): int
    {
        return (int) round((hrtime(true) - $startedNs) / 1_000_000);
    }
}
