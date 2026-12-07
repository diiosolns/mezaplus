<?php

namespace App\Enums\Billing;

enum PlanStatus: string
{
    case Active = 'active';
    /** No new subscriptions; existing subscribers keep it. */
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Archived => __('Archived'),
        };
    }
}
