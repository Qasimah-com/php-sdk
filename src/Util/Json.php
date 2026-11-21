<?php

declare(strict_types=1);

namespace Qasimha\Util;

use JsonException;

final class Json
{
    private const ENCODE_FLAGS = JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_THROW_ON_ERROR;

    private function __construct()
    {
    }

    /** @param array<string, mixed> $data */
    public static function encode(array $data): string
    {
        return json_encode($data, self::ENCODE_FLAGS);
    }

    /** @throws JsonException */
    public static function decode(string $json): mixed
    {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed>|null */
    public static function decodeObject(string $json): ?array
    {
        if (trim($json) === '') {
            return null;
        }
        try {
            $decoded = self::decode($json);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            return null;
        }

        return Arr::assoc($decoded);
    }
}
