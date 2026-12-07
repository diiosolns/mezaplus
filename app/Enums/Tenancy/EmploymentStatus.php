<?php

namespace App\Enums\Tenancy;

/** employee_profiles.employment_status; mirrors the membership's access state. */
enum EmploymentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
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
