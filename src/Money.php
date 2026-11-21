<?php

declare(strict_types=1);

namespace Qasimha;

use Qasimha\Exception\ValidationException;

final class Money
{
    private function __construct()
    {
    }

    /**
     * The amount in whole halalas (1 SAR = 100 halalas). Refuses anything finer than two decimals
     * so an identity check never depends on float equality.
     */
    public static function halalas(float|int|string $amount, string $field = 'amount'): int
    {
        if (is_int($amount)) {
            return $amount * 100;
        }
        if (is_float($amount)) {
            if (!is_finite($amount)) {
                throw ValidationException::forField($field, 'must be a finite number');
            }
            // Six decimals hide binary noise (1302.1 is stored as 1302.09999…) while keeping any real
            // third decimal visible.
            $amount = number_format($amount, 6, '.', '');
        }

        if (preg_match('/^\s*(-?)(\d+)(?:\.(\d*))?\s*$/', $amount, $match) !== 1) {
            throw ValidationException::forField($field, 'must be a decimal number');
        }
        $fraction = rtrim($match[3] ?? '', '0');
        if (strlen($fraction) > 2) {
            throw ValidationException::forField($field, 'must not have more than two decimal places');
        }
        $halalas = ((int) $match[2]) * 100 + (int) str_pad($fraction, 2, '0');

        return $match[1] === '-' ? -$halalas : $halalas;
    }

    public static function normalize(float|int|string $amount, string $field = 'amount'): float
    {
        return self::toAmount(self::halalas($amount, $field));
    }

    /** Always a float so the JSON body carries a decimal (250.0), never an integer literal. */
    public static function toAmount(int $halalas): float
    {
        return $halalas / 100;
    }

    public static function format(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }
}
