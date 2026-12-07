<?php

namespace App\DTOs\Billing;

use App\Models\Billing\Invoice;

/** Outcome of SubscriptionService::changePlan(). */
final readonly class PlanChangeResult
{
    /** The plan switched now (trial, restricted or platform change). */
    public const SWITCHED = 'switched';

    /** An upgrade invoice was issued; the plan switches when it is paid. */
    public const INVOICED = 'invoiced';

    /** A downgrade takes effect at the end of the current period. */
    public const SCHEDULED = 'scheduled';

    /** A scheduled downgrade was withdrawn (the current plan was chosen again). */
    public const UNSCHEDULED = 'unscheduled';

    public function __construct(
        public string $outcome,
        public ?Invoice $invoice = null,
    ) {}
}
