<?php

namespace App\Events\Campaign;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A voucher was claimed (SRS §10). Dispatched after commit; carries ids only, never the code. */
final class CouponClaimed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $couponId,
        public readonly int $campaignId,
        public readonly ?int $branchId,
        public readonly ?int $visitorId,
        public readonly ?int $customerId = null,
    ) {}
}
