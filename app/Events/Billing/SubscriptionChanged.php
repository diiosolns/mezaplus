<?php

namespace App\Events\Billing;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A subscription changed (started, renewed, plan changed, cancelled, resumed, extended).
 * Dispatched after commit; carries ids only. Later phases (analytics) listen to it.
 */
final class SubscriptionChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $subscriptionId,
        public readonly string $change,
    ) {}
}
