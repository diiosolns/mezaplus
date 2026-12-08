<?php

namespace App\Events\Campaign;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A voucher was redeemed by a cashier (SRS §10). Dispatched after commit. */
final class CouponRedeemed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $couponId,
        public readonly int $redemptionId,
        public readonly int $campaignId,
        public readonly int $branchId,
        public readonly ?int $visitorId,
        public readonly ?int $customerId = null,
    ) {}
}
