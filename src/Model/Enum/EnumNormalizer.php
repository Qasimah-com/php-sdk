<?php

declare(strict_types=1);

namespace Qasimha\Model\Enum;

final class EnumNormalizer
{
    private function __construct()
    {
    }

    /**
     * The API serialises some enums as integers and the documented contract is the name; both are
     * accepted and an unknown value is passed through as a string rather than thrown on.
     *
     * @param array<int, string> $names
     */
    public static function normalize(array $names, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $value = (int) $value;
        }
        if (is_int($value)) {
            return $names[$value] ?? (string) $value;
        }
        if (is_string($value)) {
            foreach ($names as $name) {
                if (strcasecmp($name, $value) === 0) {
                    return $name;
                }
            }

            return $value;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : null;
    }
}
