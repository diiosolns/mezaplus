<?php

namespace App\DTOs\Access;

use App\Models\Tenancy\EmployeeInvitation;

/** A newly issued invitation and its plain token (shown nowhere; only emailed). */
final readonly class InvitationResult
{
    public function __construct(
        public EmployeeInvitation $invitation,
        #[\SensitiveParameter] public string $plainToken,
    ) {}
}
