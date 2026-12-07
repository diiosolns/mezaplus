<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * DECIMAL(18,2) money held as strings, never floats. format() for display; the arithmetic
 * helpers work in integer cents (bcmath is not required on the host).
 * Example: Money::format('15000.00') => "TZS 15,000".
 */
final class Money
{
    public static function format(string|int $amount, ?string $currency = null, bool $showCents = false): string
    {
        $currency ??= (string) config('restaurant.default_currency', 'TZS');
        $amount = (string) $amount;

        if (! preg_match('/^(-)?(\d{1,16})(?:\.(\d{1,2}))?$/', $amount, $m)) {
            throw new InvalidArgumentException('Money amount must be a decimal string with at most 2 fraction digits.');
        }

        $negative = $m[1] === '-';
        $whole = ltrim($m[2], '0') === '' ? '0' : ltrim($m[2], '0');
        $cents = str_pad($m[3] ?? '', 2, '0');
        $grouped = strrev(implode(',', str_split(strrev($whole), 3)));

        $value = $grouped.($showCents || $cents !== '00' ? '.'.$cents : '');

        return ($negative && ($whole !== '0' || $cents !== '00') ? '-' : '').$currency.' '.$value;
    }

    /** "15000.5" => 1500050 (cents). */
    public static function toCents(string|int $amount): int
    {
        $amount = trim((string) $amount);

        if (! preg_match('/^(-)?(\d{1,16})(?:\.(\d{1,2}))?$/', $amount, $m)) {
            throw new InvalidArgumentException('Money amount must be a decimal string with at most 2 fraction digits.');
        }

        $cents = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return $m[1] === '-' ? -$cents : $cents;
    }

    /** 1500050 => "15000.50". */
    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function add(string ...$amounts): string
    {
        return self::fromCents(array_sum(array_map(self::toCents(...), $amounts)));
    }

    public static function subtract(string $a, string $b): string
    {
        return self::fromCents(self::toCents($a) - self::toCents($b));
    }

    /** Compare two amounts: -1, 0 or 1. */
    public static function compare(string $a, string $b): int
    {
        return self::toCents($a) <=> self::toCents($b);
    }

    /** amount × quantity. */
    public static function multiply(string $amount, int $quantity): string
    {
        return self::fromCents(self::toCents($amount) * $quantity);
    }

    /** amount × percent / 100, rounded half up to the cent. */
    public static function percentOf(string $amount, string $percent): string
    {
        // Percent with up to 2 decimals → basis points.
        $basisPoints = self::toCents($percent);
        $numerator = self::toCents($amount) * $basisPoints;

        return self::fromCents(intdiv($numerator + ($numerator >= 0 ? 5000 : -5000), 10000));
    }

    /** amount × numerator / denominator, rounded down to a whole currency unit (credits). */
    public static function proRataWhole(string $amount, int $numerator, int $denominator): string
    {
        if ($denominator <= 0 || $numerator <= 0) {
            return '0.00';
        }

        $numerator = min($numerator, $denominator);
        $wholeUnits = intdiv(intdiv(self::toCents($amount), 100) * $numerator, $denominator);

        return self::fromCents($wholeUnits * 100);
    }
}
