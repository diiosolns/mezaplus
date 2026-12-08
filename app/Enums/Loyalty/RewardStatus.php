<?php

namespace App\Enums\Loyalty;

/** loyalty_rewards.status: only active rewards can be claimed. */
enum RewardStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Hidden'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-green-lt',
            self::Inactive => 'bg-secondary-lt',
            self::Archived => 'bg-dark-lt',
        };
    }
}
