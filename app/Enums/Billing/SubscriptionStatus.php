<?php

namespace App\Enums\Billing;

/**
 * Subscription lifecycle (SRS §11.3, ADR-0014): trial → active → grace → restricted;
 * payment restores access. The effective status is computed from dates on every check
 * (SubscriptionService::effectiveStatus); the stored value is what the expiry job last
 * applied (for listings and transition events).
 */
enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case Grace = 'grace';
    case Restricted = 'restricted';

    /** Workspace fully usable (grace shows a warning but works). */
    public function allowsWorkspace(): bool
    {
        return $this !== self::Restricted;
    }

    public function label(): string
    {
        return match ($this) {
            self::Trialing => __('Trial'),
            self::Active => __('Active'),
            self::Grace => __('Grace period'),
            self::Restricted => __('Restricted'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Trialing => 'bg-blue-lt',
            self::Active => 'bg-green-lt',
            self::Grace => 'bg-yellow-lt',
            self::Restricted => 'bg-red-lt',
        };
    }
}
