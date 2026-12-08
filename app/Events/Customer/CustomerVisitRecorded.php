<?php

namespace App\Events\Customer;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A staff-verified visit was recorded (ADR-0019 §11). Dispatched after commit; Phase 10 awards
 * visit stamps from it, Phase 11 counts verified visits.
 */
final class CustomerVisitRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $visitId,
        public readonly int $customerId,
        public readonly int $branchId,
    ) {}
}
