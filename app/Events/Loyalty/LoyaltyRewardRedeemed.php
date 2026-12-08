<?php

namespace App\Events\Loyalty;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * SRS §10 LoyaltyRewardRedeemed (ADR-0020). Staff used a reward voucher at a branch. Dispatched after commit;
 * RecordLoyaltyEngagement writes an engagement event for reports (Phase 11).
 */
final class LoyaltyRewardRedeemed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $accountId,
        public readonly int $customerId,
        public readonly ?int $branchId,
        public readonly int $subjectId,
        public readonly int $units,
    ) {}
}
