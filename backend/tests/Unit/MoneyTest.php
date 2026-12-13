<?php

namespace Tests\Unit;

use App\Services\Money;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('exactAmounts')]
    public function test_converts_exact_decimal_amounts_to_signed_cents(string|int $amount, int $expected): void
    {
        $this->assertSame($expected, Money::cents($amount));
    }

    public static function exactAmounts(): array
    {
        return [
            'zero' => ['0', 0],
            'whole units' => [85, 8500],
            'one decimal place' => ['12.3', 1230],
            'two decimal places' => ['12.34', 1234],
            'negative fraction' => ['-0.50', -50],
            'negative amount' => ['-1.25', -125],
            'negative zero' => ['-0.00', 0],
            'leading zeroes and sign' => ['+00012.05', 1205],
            'surrounding whitespace' => [' 12.05 ', 1205],
            'beyond floating point integer precision' => ['90071992547409.93', 9007199254740993],
            'maximum cents' => ['92233720368547758.07', PHP_INT_MAX],
            'minimum cents' => ['-92233720368547758.08', PHP_INT_MIN],
        ];
    }

    #[DataProvider('centAmounts')]
    public function test_formats_cents_without_rounding_or_losing_precision(int $cents, string $expected): void
    {
        $this->assertSame($expected, Money::decimal($cents));
    }

    public static function centAmounts(): array
    {
        return [
            [0, '0.00'], [1, '0.01'], [-1, '-0.01'],
            [50, '0.50'], [-125, '-1.25'], [1230, '12.30'],
            [9007199254740993, '90071992547409.93'],
            [PHP_INT_MAX, '92233720368547758.07'],
            [PHP_INT_MIN, '-92233720368547758.08'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_rejects_inexact_or_malformed_amounts(string|float $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::cents($amount);
    }

    public static function invalidAmounts(): array
    {
        return [
            [''], ['abc'], ['1,000.00'], ['1e2'], ['1.001'], ['--1'], ['.50'],
            [0.1], [1.005], [INF], [NAN],
        ];
    }

    #[DataProvider('overflowAmounts')]
    public function test_rejects_cents_outside_the_integer_range(string $amount): void
    {
        $this->expectException(OverflowException::class);
        Money::cents($amount);
    }

    public static function overflowAmounts(): array
    {
        return [['92233720368547758.08'], ['-92233720368547758.09'], ['999999999999999999999.00']];
    }
}
