<?php

namespace App\Events\Access;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * SRS §10.2 EmployeeInvited. Delivered after the invitation commits. Carries ids only —
 * never the token (the token travels only in the encrypted, queued invitation email).
 */
final class EmployeeInvited implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $invitationId,
        public readonly ?int $invitedBy,
        public readonly bool $resent = false,
    ) {}
}
