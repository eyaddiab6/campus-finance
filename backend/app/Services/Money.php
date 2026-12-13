<?php

namespace App\Services;

final class Money
{
    public static function cents(string|int|float $amount): int
    {
        // A float may already have lost precision before it reaches this method.
        if (is_float($amount)) {
            throw new \InvalidArgumentException('Money amounts must be decimal strings or whole-unit integers.');
        }

        if (! preg_match('/\A([+-]?)([0-9]+)(?:\.([0-9]{1,2}))?\z/', trim((string) $amount), $parts)) {
            throw new \InvalidArgumentException('Money amounts must have at most two decimal places.');
        }

        $negative = $parts[1] === '-';
        $digits = ltrim($parts[2].str_pad($parts[3] ?? '', 2, '0'), '0');
        $digits = $digits === '' ? '0' : $digits;
        $limit = $negative ? substr((string) PHP_INT_MIN, 1) : (string) PHP_INT_MAX;

        if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new \OverflowException('Money amount exceeds the integer cents range.');
        }

        return (int) ($negative ? '-'.$digits : $digits);
    }

    public static function decimal(int $cents): string
    {
        $digits = (string) $cents;
        $negative = $digits[0] === '-';
        $digits = str_pad($negative ? substr($digits, 1) : $digits, 3, '0', STR_PAD_LEFT);

        return ($negative ? '-' : '').substr($digits, 0, -2).'.'.substr($digits, -2);
    }
}
