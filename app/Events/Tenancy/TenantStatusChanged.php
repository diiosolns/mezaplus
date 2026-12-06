<?php

namespace App\Events\Tenancy;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Delivered after the status change commits (Phase 04/07 use it to refresh caches). */
final class TenantStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $actorId,
    ) {}
}
