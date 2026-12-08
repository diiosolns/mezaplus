<?php

namespace App\DTOs\Customer;

use App\Models\Customer\CustomerVisit;

/** A recorded visit; $replayed is true when the same idempotency key had already recorded it. */
final class VisitResult
{
    public function __construct(
        public readonly CustomerVisit $visit,
        public readonly bool $replayed,
    ) {}
}
