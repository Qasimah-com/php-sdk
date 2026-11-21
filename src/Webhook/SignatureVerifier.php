<?php

declare(strict_types=1);

namespace Qasimha\Webhook;

use Qasimha\Exception\WebhookSignatureException;

final class SignatureVerifier
{
    private const HEX_SHA256 = '/^[0-9a-f]{64}$/i';

    private function __construct()
    {
    }

    /** @throws WebhookSignatureException */
    public static function verify(
        string $rawBody,
        ?string $signatureHeader,
        ?string $timestampHeader,
        string $secret,
        int $tolerance,
        int $now
    ): void {
        $signatureHeader = trim((string) $signatureHeader);
        if ($signatureHeader === '') {
            throw new WebhookSignatureException(
                WebhookSignatureException::MISSING_HEADER,
                'The X-Qasimha-Signature header is missing'
            );
        }

        if (stripos($signatureHeader, 'sha256=') === 0) {
            self::verifyLegacy($rawBody, substr($signatureHeader, 7), $timestampHeader, $secret, $tolerance, $now);

            return;
        }

        self::verifyTimestamped($rawBody, $signatureHeader, $secret, $tolerance, $now);
    }

    private static function verifyLegacy(
        string $rawBody,
        string $hex,
        ?string $timestampHeader,
        string $secret,
        int $tolerance,
        int $now
    ): void {
        if (preg_match(self::HEX_SHA256, $hex) !== 1) {
            throw new WebhookSignatureException(
                WebhookSignatureException::MALFORMED_HEADER,
                'The sha256= signature is not a 64-character hex digest'
            );
        }
        if ($timestampHeader !== null && trim($timestampHeader) !== '') {
            self::checkTolerance(trim($timestampHeader), $tolerance, $now);
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (!hash_equals($expected, strtolower($hex))) {
            throw new WebhookSignatureException(
                WebhookSignatureException::SIGNATURE_MISMATCH,
                'The webhook signature does not match the body'
            );
        }
    }

    private static function verifyTimestamped(
        string $rawBody,
        string $header,
        string $secret,
        int $tolerance,
        int $now
    ): void {
        $timestamp = null;
        $candidates = [];
        foreach (explode(',', $header) as $pair) {
            $parts = explode('=', trim($pair), 2);
            if (count($parts) !== 2) {
                continue;
            }
            [$key, $value] = [trim($parts[0]), trim($parts[1])];
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1' && preg_match(self::HEX_SHA256, $value) === 1) {
                $candidates[] = strtolower($value);
            }
        }
        if ($timestamp === null || $candidates === []) {
            throw new WebhookSignatureException(
                WebhookSignatureException::MALFORMED_HEADER,
                'The signature header must carry t=<unix seconds> and at least one v1=<hex digest>'
            );
        }
        self::checkTolerance($timestamp, $tolerance, $now);

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        foreach ($candidates as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return;
            }
        }

        throw new WebhookSignatureException(
            WebhookSignatureException::SIGNATURE_MISMATCH,
            'None of the v1 signatures matches the body'
        );
    }

    private static function checkTolerance(string $timestamp, int $tolerance, int $now): void
    {
        if (ctype_digit($timestamp) !== true) {
            throw new WebhookSignatureException(
                WebhookSignatureException::MALFORMED_HEADER,
                'The webhook timestamp is not a unix time in seconds'
            );
        }
        if (abs($now - (int) $timestamp) > $tolerance) {
            throw new WebhookSignatureException(
                WebhookSignatureException::TIMESTAMP_OUTSIDE_TOLERANCE,
                sprintf('The webhook timestamp is outside the %d second tolerance', $tolerance)
            );
        }
    }
}
