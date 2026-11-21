<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Webhook\EventType;

/** The fields shared by create and update, validated the way the API validates them. */
final class WebhookEndpointFields
{
    public const URL_MAX_LENGTH = 1024;
    public const DESCRIPTION_MAX_LENGTH = 200;

    private function __construct()
    {
    }

    /** @param array<string, mixed> $input */
    public static function url(array $input, Validator $validator, bool $required): ?string
    {
        $value = $required
            ? $validator->requiredString($input, 'url', 'Url', self::URL_MAX_LENGTH)
            : $validator->optionalString($input, 'url', 'Url', self::URL_MAX_LENGTH);
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/[\s\x00-\x1F\x7F]/', $value) === 1) {
            $validator->error('Url', 'must not contain whitespace or control characters');

            return null;
        }
        $parts = parse_url($value);
        $scheme = $parts === false ? '' : strtolower((string) ($parts['scheme'] ?? ''));
        $host = $parts === false ? '' : (string) ($parts['host'] ?? '');
        if ($scheme !== 'https') {
            $validator->error('Url', 'must use https://');

            return null;
        }
        if ($host === '') {
            $validator->error('Url', 'must be an absolute URL');

            return null;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            $validator->error('Url', 'must not carry credentials');

            return null;
        }
        if (isset($parts['fragment']) || str_contains($value, '#')) {
            $validator->error('Url', 'must not carry a fragment');

            return null;
        }

        return $value;
    }

    /** @param array<string, mixed> $input */
    public static function description(array $input, Validator $validator): ?string
    {
        return $validator->optionalString($input, 'description', 'Description', self::DESCRIPTION_MAX_LENGTH);
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string>|null
     */
    public static function events(array $input, Validator $validator): ?array
    {
        $raw = $input['events'] ?? null;
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            $validator->error('Events', 'must be a list of event names');

            return null;
        }
        $events = [];
        $index = 0;
        foreach ($raw as $entry) {
            $field = sprintf('Events[%d]', $index++);
            $name = is_string($entry) ? EventType::normalize($entry) : null;
            if ($name === null) {
                $validator->error($field, 'must be one of ' . implode(', ', EventType::ALL));
                continue;
            }
            if (!in_array($name, $events, true)) {
                $events[] = $name;
            }
        }

        return $events;
    }
}
