<?php

namespace App\Services\Campaign;

/**
 * Voucher codes and holder tokens (ADR-0018 §6–7).
 *
 * - Code: 10 characters of Crockford base32 (0-9 and A-Z without I, L, O, U), about 50 bits
 *   from random_bytes, shown as XXXXX-XXXXX. Typing is forgiving: case, spaces and dashes are
 *   ignored, and O/I/L are read as 0/1/1.
 * - Stored only as HMAC-SHA256(tenant id | code, APP_KEY) for lookup, plus the last four
 *   characters for staff lists. Codes are unique per restaurant (unique index on the hash).
 * - Holder token: 40 random base62 characters, stored as SHA-256 only.
 */
final class VoucherCode
{
    public const LENGTH = 10;

    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generate(): string
    {
        $code = '';
        foreach (str_split(random_bytes(self::LENGTH)) as $byte) {
            // 256 is a multiple of 32: no modulo bias.
            $code .= self::ALPHABET[ord($byte) % 32];
        }

        return $code;
    }

    /** Canonical form of what a person typed, or null when it cannot be a code. */
    public static function normalize(string $input): ?string
    {
        $code = strtoupper(preg_replace('/[\s\-]+/', '', $input) ?? '');
        $code = strtr($code, ['O' => '0', 'I' => '1', 'L' => '1']);

        if (strlen($code) !== self::LENGTH || strspn($code, self::ALPHABET) !== self::LENGTH) {
            return null;
        }

        return $code;
    }

    public static function hash(int $tenantId, string $code): string
    {
        return hash_hmac('sha256', 'voucher|'.$tenantId.'|'.$code, (string) config('app.key'));
    }

    public static function suffix(string $code): string
    {
        return substr($code, -4);
    }

    public static function display(string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    public static function token(): string
    {
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $token = '';
        while (strlen($token) < 40) {
            foreach (str_split(random_bytes(48)) as $byte) {
                $value = ord($byte);
                if ($value < 248 && strlen($token) < 40) {
                    $token .= $alphabet[$value % 62];
                }
            }
        }

        return $token;
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isWellFormedToken(string $token): bool
    {
        return preg_match('/^[0-9A-Za-z]{40}$/', $token) === 1;
    }
}
