<?php

namespace App\Events\Customer;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A staff-verified visit was recorded (ADR-0019 §11). Dispatched after commit. Loyalty units are
 * earned inside the visit's transaction (ADR-0020 §4), not from this event; Phase 11 counts visits.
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
