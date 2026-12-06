<?php

namespace App\Events\Tenancy;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * SRS §10.2 TenantRegistered. Dispatched inside the onboarding transaction but delivered
 * only after it commits (never for a rolled-back registration). Carries ids, not models,
 * so queued listeners re-read committed state and establish tenant context explicitly.
 */
final class TenantRegistered implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $ownerId,
        public readonly string $source,
        public readonly bool $ownerCreated,
    ) {}
}
