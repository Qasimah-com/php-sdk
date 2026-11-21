<?php

declare(strict_types=1);

namespace Qasimha\Http;

final class Backoff
{
    public const BASE_MS = 500;
    public const MAX_MS = 8000;
    public const JITTER_MS = 250;
    public const RETRY_AFTER_CAP_SECONDS = 30;

    private function __construct()
    {
    }

    /** @param int $failedAttempts attempts made so far, so the first retry waits 2^1 × 500 ms */
    public static function delayMs(int $failedAttempts, ?string $retryAfter = null, ?int $now = null): int
    {
        $seconds = self::retryAfterSeconds($retryAfter, $now);
        if ($seconds !== null) {
            return min($seconds, self::RETRY_AFTER_CAP_SECONDS) * 1000;
        }

        return min((2 ** max(0, $failedAttempts)) * self::BASE_MS, self::MAX_MS) + random_int(0, self::JITTER_MS);
    }

    public static function retryAfterSeconds(?string $header, ?int $now = null): ?int
    {
        if ($header === null) {
            return null;
        }
        $header = trim($header);
        if ($header === '') {
            return null;
        }
        if (ctype_digit($header)) {
            return (int) $header;
        }
        $timestamp = strtotime($header);
        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - ($now ?? time()));
    }
}
