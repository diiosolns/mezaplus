<?php

namespace App\Events\Loyalty;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * SRS §10 LoyaltyPointsEarned (ADR-0020). Units were earned at a verified visit (earn and bonus entries). Dispatched after commit;
 * RecordLoyaltyEngagement writes an engagement event for reports (Phase 11).
 */
final class LoyaltyPointsEarned implements ShouldDispatchAfterCommit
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
