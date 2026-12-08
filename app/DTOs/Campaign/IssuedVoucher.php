<?php

namespace App\DTOs\Campaign;

use App\Models\Campaign\Coupon;

/**
 * A freshly claimed voucher: the only moment the plain code and the holder's link token exist
 * outside the browser. Neither is stored in clear (ADR-0018 §6–7).
 */
final class IssuedVoucher
{
    public function __construct(
        public readonly Coupon $coupon,
        public readonly string $code,
        public readonly string $token,
    ) {}
}
