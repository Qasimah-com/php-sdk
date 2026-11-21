<?php

declare(strict_types=1);

namespace Qasimha\Request;

final class MerchantUrl
{
    public const MAX_LENGTH = 1024;
    public const FIELD = 'MerchantUrl';

    private const NOT_CUSTOM_SCHEMES = ['http', 'https', 'javascript', 'data', 'file', 'blob', 'vbscript'];
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1'];

    private function __construct()
    {
    }

    /**
     * The return URLs of the hosted checkout, validated the way the API validates them. Returns the
     * object to send, or null when none was given.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>|null
     */
    public static function normalize(array $input, Validator $validator): ?array
    {
        $object = $validator->optionalObject($input, 'merchantUrl', self::FIELD);
        if ($object === null) {
            return null;
        }

        $urls = [];
        foreach (['success', 'failure', 'cancel'] as $key) {
            $url = self::url($object, $key, self::FIELD . '.' . ucfirst($key), $validator);
            if ($url !== null) {
                $urls[$key] = $url;
            }
        }

        if (($object['notification'] ?? null) !== null) {
            $validator->error(self::FIELD . '.Notification', 'is reserved and must not be set');
        }
        if (self::given($object, 'success') && !self::given($object, 'failure')) {
            $validator->error(self::FIELD . '.Failure', 'is required when success is given');
        }
        if (self::given($object, 'failure') && !self::given($object, 'success')) {
            $validator->error(self::FIELD . '.Success', 'is required when failure is given');
        }
        if (self::given($object, 'cancel') && !self::given($object, 'success') && !self::given($object, 'failure')) {
            $validator->error(self::FIELD . '.Success', 'is required when cancel is given');
            $validator->error(self::FIELD . '.Failure', 'is required when cancel is given');
        }

        return $urls === [] ? null : $urls;
    }

    /** @param array<string, mixed> $object */
    private static function given(array $object, string $key): bool
    {
        $value = $object[$key] ?? null;

        return $value !== null && $value !== '';
    }

    /** @param array<string, mixed> $object */
    private static function url(array $object, string $key, string $field, Validator $validator): ?string
    {
        $value = $object[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            $validator->error($field, 'must be a string');

            return null;
        }
        if (mb_strlen($value) > self::MAX_LENGTH) {
            $validator->error($field, sprintf('must be at most %d characters', self::MAX_LENGTH));

            return null;
        }
        if (preg_match('/[\s\x00-\x1F\x7F]/', $value) === 1) {
            $validator->error($field, 'must not contain whitespace or control characters');

            return null;
        }
        if (str_contains($value, '#')) {
            $validator->error($field, 'must not carry a fragment');

            return null;
        }

        $parts = parse_url($value);
        $scheme = $parts === false ? '' : strtolower((string) ($parts['scheme'] ?? ''));
        $host = $parts === false ? '' : strtolower((string) ($parts['host'] ?? ''));
        if ($scheme === '') {
            $validator->error($field, 'must be an absolute URL');

            return null;
        }
        if ($scheme === 'https') {
            if ($host === '') {
                $validator->error($field, 'must be an absolute URL');

                return null;
            }
        } elseif ($scheme === 'http') {
            if (!in_array($host, self::LOOPBACK_HOSTS, true)) {
                $validator->error($field, 'may use http:// only with localhost or 127.0.0.1');

                return null;
            }
        } elseif (in_array($scheme, self::NOT_CUSTOM_SCHEMES, true) || strlen($scheme) < 3) {
            $validator->error(
                $field,
                'must use https://, http://localhost, or a custom app scheme of at least 3 characters'
            );

            return null;
        }

        return $value;
    }
}
