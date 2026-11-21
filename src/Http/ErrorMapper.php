<?php

declare(strict_types=1);

namespace Qasimha\Http;

use Qasimha\Exception\ApiException;
use Qasimha\Exception\AuthenticationException;
use Qasimha\Exception\ConflictException;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\NotFoundException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\PermissionException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\RateLimitException;
use Qasimha\Exception\ServerException;
use Qasimha\Exception\ValidationException;
use Qasimha\Model\FieldError;
use Qasimha\Util\Arr;

final class ErrorMapper
{
    public const DUPLICATE_ORDER_REFERENCE = 'DUPLICATE_ORDER_REFERENCE';
    public const ORDER_DECLINED = 'ORDER_DECLINED';
    public const REQUEST_IN_PROGRESS = 'REQUEST_IN_PROGRESS';

    private function __construct()
    {
    }

    /** @param array<string, mixed>|null $envelope */
    public static function map(
        TransportResponse $response,
        ?array $envelope,
        ?string $requestId,
        int $attempt,
        ?int $now = null
    ): QasimhaException {
        $status = $response->statusCode;
        $code = $envelope === null ? null : Arr::string($envelope, 'code');
        $message = self::message($envelope, $status);
        $errors = self::fieldErrors($envelope);
        $data = $envelope === null ? null : Arr::array($envelope, 'data');

        if ($status === 401) {
            return new AuthenticationException($message, $code, $status, $requestId, $errors, $envelope);
        }
        if ($status === 403) {
            return new PermissionException($message, $code, $status, $requestId, $errors, $envelope);
        }
        if ($status === 404) {
            return new NotFoundException($message, $code, $status, $requestId, $errors, $envelope);
        }
        if ($status === 429) {
            $retryAfter = Backoff::retryAfterSeconds($response->header('Retry-After'), $now);

            return new RateLimitException($message, $retryAfter, $code, $status, $requestId, $errors, $envelope);
        }
        if ($status === 400 || $code === 'VALIDATION_ERROR') {
            return new ValidationException($message, $code, $status, $requestId, $errors, $envelope);
        }
        if ($code === self::DUPLICATE_ORDER_REFERENCE) {
            return new DuplicateOrderReferenceException(
                $message,
                $data === null ? null : Arr::string($data, 'installmentId'),
                $data === null ? null : Arr::string($data, 'paymentUrl'),
                $attempt,
                $code,
                $status,
                $requestId,
                $errors,
                $envelope
            );
        }
        if ($code === self::ORDER_DECLINED) {
            return new OrderDeclinedException(
                $message,
                $data === null ? null : Arr::string($data, 'installmentId'),
                $code,
                $status,
                $requestId,
                $errors,
                $envelope
            );
        }
        if ($status === 409) {
            return new ConflictException($message, $code, $status, $requestId, $errors, $envelope);
        }
        if ($status >= 500) {
            return new ServerException($message, $code, $status, $requestId, $errors, $envelope);
        }

        return new ApiException($message, $code, $status, $requestId, $errors, $envelope);
    }

    /** @param array<string, mixed>|null $envelope */
    private static function message(?array $envelope, int $status): string
    {
        $message = $envelope === null ? null : Arr::string($envelope, 'message');
        if ($message !== null && $message !== '') {
            return $message;
        }

        return match (true) {
            $status === 401 => 'Authentication failed: the API key is missing, invalid or revoked (HTTP 401)',
            $status === 403 => 'Permission denied: the API key lacks the scope this call requires (HTTP 403)',
            $status === 404 => 'Not found (HTTP 404)',
            $status === 429 => 'Rate limited (HTTP 429)',
            $status >= 500 => sprintf('The API answered HTTP %d', $status),
            default => sprintf('Unexpected API response (HTTP %d)', $status),
        };
    }

    /**
     * @param array<string, mixed>|null $envelope
     * @return list<FieldError>
     */
    public static function fieldErrors(?array $envelope): array
    {
        if ($envelope === null) {
            return [];
        }
        $errors = [];
        foreach (Arr::listOfArrays($envelope, 'errors') as $error) {
            $errors[] = new FieldError(Arr::string($error, 'field') ?? '', Arr::string($error, 'message') ?? '');
        }

        return $errors;
    }
}
