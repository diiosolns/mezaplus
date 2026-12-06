<?php

namespace App\Enums\Tenancy;

/** Membership lifecycle; Phase 03 adds invitation/deactivation flows. */
enum MembershipStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
