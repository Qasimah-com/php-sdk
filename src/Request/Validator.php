<?php

declare(strict_types=1);

namespace Qasimha\Request;

use Qasimha\Exception\ValidationException;
use Qasimha\Model\FieldError;
use Qasimha\Money;

final class Validator
{
    /** @var list<FieldError> */
    private array $errors = [];

    public function error(string $field, string $message): void
    {
        $this->errors[] = new FieldError($field, $message);
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function throwIfErrors(): void
    {
        if ($this->errors !== []) {
            throw ValidationException::fromFieldErrors($this->errors);
        }
    }

    /** @param array<string, mixed> $input */
    public function requiredString(array $input, string $key, string $field, ?int $maxLength = null): ?string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            $this->error($field, 'is required');

            return null;
        }

        return $this->boundedString($value, $field, $maxLength);
    }

    /** @param array<string, mixed> $input */
    public function optionalString(array $input, string $key, string $field, ?int $maxLength = null): ?string
    {
        $value = $input[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            $this->error($field, 'must be a string');

            return null;
        }

        return $this->boundedString($value, $field, $maxLength);
    }

    /**
     * @param array<string, mixed> $input
     * @return int|null halalas
     */
    public function money(
        array $input,
        string $key,
        string $field,
        bool $required,
        ?int $defaultHalalas = 0,
        bool $allowZero = true
    ): ?int {
        $value = $input[$key] ?? null;
        if ($value === null) {
            if ($required) {
                $this->error($field, 'is required');

                return null;
            }

            return $defaultHalalas;
        }
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            $this->error($field, 'must be a number');

            return null;
        }
        try {
            $halalas = Money::halalas($value, $field);
        } catch (ValidationException $exception) {
            $this->error($field, $exception->errors[0]->message);

            return null;
        }
        if ($halalas < 0) {
            $this->error($field, 'must not be negative');

            return null;
        }
        if (!$allowZero && $halalas === 0) {
            $this->error($field, 'must be greater than zero');

            return null;
        }

        return $halalas;
    }

    /** @param array<string, mixed> $input */
    public function positiveInt(array $input, string $key, string $field, bool $required, ?int $default = null): ?int
    {
        $value = $input[$key] ?? null;
        if ($value === null) {
            if ($required) {
                $this->error($field, 'is required');
            }

            return $default;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            $this->error($field, 'must be a whole number');

            return null;
        }
        if ($value < 1) {
            $this->error($field, 'must be at least 1');

            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    public function requiredObject(array $input, string $key, string $field): ?array
    {
        $value = $input[$key] ?? null;
        if (!is_array($value) || $value === []) {
            $this->error($field, 'is required');

            return null;
        }

        return self::assoc($value);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    public function optionalObject(array $input, string $key, string $field): ?array
    {
        $value = $input[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            $this->error($field, 'must be an object');

            return null;
        }

        return $value === [] ? null : self::assoc($value);
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    public function oneOf(array $input, string $key, string $field, array $allowed, ?string $default): ?string
    {
        $value = $input[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        if (!is_string($value)) {
            $this->error($field, 'must be one of ' . implode(', ', $allowed));

            return null;
        }
        foreach ($allowed as $candidate) {
            if (strcasecmp($candidate, $value) === 0) {
                return $candidate;
            }
        }
        $this->error($field, 'must be one of ' . implode(', ', $allowed));

        return null;
    }

    /**
     * @param array<mixed> $value
     * @return array<string, mixed>
     */
    public static function assoc(array $value): array
    {
        $result = [];
        foreach ($value as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }

    private function boundedString(string $value, string $field, ?int $maxLength): ?string
    {
        if ($maxLength !== null && mb_strlen($value) > $maxLength) {
            $this->error($field, sprintf('must be at most %d characters', $maxLength));

            return null;
        }

        return $value;
    }
}
