<?php

namespace App\Events\Billing;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * SRS §10.2 SubscriptionExpired: a restaurant became restricted (unpaid after grace, or a
 * cancelled subscription ended). Dispatched after commit; carries ids only.
 */
final class SubscriptionExpired implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $subscriptionId,
        public readonly bool $cancelled,
    ) {}
}
