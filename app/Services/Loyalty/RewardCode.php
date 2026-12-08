<?php

namespace App\Services\Loyalty;

use App\Services\Campaign\VoucherCode;

/**
 * Reward voucher codes (ADR-0020 §10): the voucher code format of Phase 08 (10 Crockford base32
 * characters, forgiving input), hashed with a different purpose so a reward code and an offer
 * voucher can never be confused.
 */
final class RewardCode
{
    public static function generate(): string
    {
        return VoucherCode::generate();
    }

    public static function normalize(string $input): ?string
    {
        return VoucherCode::normalize($input);
    }

    public static function hash(int $tenantId, string $code): string
    {
        return hash_hmac('sha256', 'loyalty-reward|'.$tenantId.'|'.$code, (string) config('app.key'));
    }

    public static function display(string $code): string
    {
        return VoucherCode::display($code);
    }
}
