<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\Exception\ValidationException;
use Qasimha\Money;

final class MoneyTest extends TestCase
{
    /** @return iterable<string, array{0: float|int|string, 1: int}> */
    public static function exactAmounts(): iterable
    {
        yield 'integer' => [1302, 130200];
        yield 'float with binary noise' => [1302.10, 130210];
        yield 'float whole' => [899.0, 89900];
        yield 'float cents' => [0.1 + 0.2, 30];
        yield 'large float' => [99999999.99, 9999999999];
        yield 'string two decimals' => ['1302.10', 130210];
        yield 'string one decimal' => ['1302.1', 130210];
        yield 'string trailing zeros' => ['12.500', 1250];
        yield 'string padded' => [' 5 ', 500];
        yield 'negative' => [-4.5, -450];
        yield 'zero' => [0, 0];
    }

    /** @dataProvider exactAmounts */
    public function testConvertsTwoDecimalAmountsToHalalas(float|int|string $amount, int $halalas): void
    {
        self::assertSame($halalas, Money::halalas($amount));
    }

    /** @return iterable<string, array{0: float|int|string}> */
    public static function refusedAmounts(): iterable
    {
        yield 'three decimals float' => [0.015];
        yield 'three decimals string' => ['1.005'];
        yield 'text' => ['abc'];
        yield 'thousands separator' => ['1,302.10'];
        yield 'infinite' => [INF];
        yield 'nan' => [NAN];
    }

    /** @dataProvider refusedAmounts */
    public function testRefusesFinerOrMalformedAmountsNamingTheField(float|int|string $amount): void
    {
        try {
            Money::halalas($amount, 'Items[2].UnitPrice');
            self::fail('expected a ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('Items[2].UnitPrice', $exception->errors[0]->field);
            self::assertSame('VALIDATION_ERROR', $exception->errorCode);
            self::assertNull($exception->httpStatus);
        }
    }

    public function testNormalizeAndFormat(): void
    {
        self::assertSame(1302.1, Money::normalize('1302.10'));
        self::assertSame('1302.10', Money::format(130210));
        self::assertSame('-0.05', Money::format(-5));
    }
}
