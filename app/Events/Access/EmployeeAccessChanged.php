<?php

namespace App\Events\Access;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A membership's access changed (joined, roles/branches updated, deactivated,
 * reactivated, ownership transferred). After commit; ids only. Later phases use it to
 * drop cached permission data.
 */
final class EmployeeAccessChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $membershipId,
        public readonly string $change,
    ) {}
}
