<?php

namespace App\Support;

/**
 * A receipt reference as typed at the till and its comparison key (ADR-0018 §10, ADR-0019 §11):
 * letters, digits, spaces and - / # . only, at most 40 characters; the key drops the
 * separators and upper-cases, so "inv-0042" and "INV 0042" are the same receipt.
 */
final class Receipt
{
    /** @return array{0: string, 1: string}|null the receipt and its key, or null when not valid */
    public static function normalise(mixed $value): ?array
    {
        $receipt = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if ($receipt === '' || mb_strlen($receipt) > 40 || preg_match('/^[A-Za-z0-9 \-\/#.]+$/', $receipt) !== 1) {
            return null;
        }

        return [$receipt, strtoupper(str_replace([' ', '-', '.', '/', '#'], '', $receipt)) ?: '0'];
    }
}
