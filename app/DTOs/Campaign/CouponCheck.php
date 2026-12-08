<?php

namespace App\DTOs\Campaign;

use App\Enums\Campaign\CouponStatus;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\Coupon;

/**
 * What a staff member sees after validating a voucher (ADR-0018 §9): read-only, nothing is
 * changed. $usable is false with a reason when the voucher cannot be redeemed here and now.
 *
 * @param  list<array{public_id: string, name: string, unit_price: string}>  $eligibleItems
 */
final class CouponCheck
{
    /**
     * @param  list<array{public_id: string, name: string, unit_price: string}>  $eligibleItems
     */
    public function __construct(
        public readonly Coupon $coupon,
        public readonly Campaign $campaign,
        public readonly CouponStatus $status,
        public readonly bool $usable,
        public readonly ?string $reason,
        public readonly ?string $message,
        public readonly array $eligibleItems,
        public readonly bool $itemsRequired,
        public readonly ?string $minSpend,
        public readonly ?int $minQuantity,
    ) {}
}
