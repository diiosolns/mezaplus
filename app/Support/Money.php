<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Formats DECIMAL(18,2) money values held as strings, without converting to float.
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
}
