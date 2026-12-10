<?php

namespace App\Services;

final class Money
{
    public static function cents(string|int|float $amount): int
    {
        $normalized = number_format((float) $amount, 2, '.', '');
        [$units, $fraction] = array_pad(explode('.', $normalized, 2), 2, '00');

        return ((int) $units * 100) + (int) str_pad($fraction, 2, '0');
    }

    public static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
