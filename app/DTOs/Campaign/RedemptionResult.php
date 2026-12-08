<?php

namespace App\DTOs\Campaign;

use App\Models\Campaign\CouponRedemption;

/** A redemption; $replayed is true when the same idempotency key had already redeemed it. */
final class RedemptionResult
{
    public function __construct(
        public readonly CouponRedemption $redemption,
        public readonly bool $replayed,
    ) {}
}
