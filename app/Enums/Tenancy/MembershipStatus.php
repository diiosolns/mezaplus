<?php

namespace App\Enums\Tenancy;

/** Membership lifecycle: inactive memberships have no access (ADR-0013). */
enum MembershipStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Deactivated'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-green-lt',
            self::Inactive => 'bg-secondary-lt',
        };
    }
}
