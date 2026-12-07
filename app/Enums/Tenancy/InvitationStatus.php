<?php

namespace App\Enums\Tenancy;

/** Derived state of an employee invitation (not stored). */
enum InvitationStatus: string
{
    case Pending = 'pending';
    case Expired = 'expired';
    case Accepted = 'accepted';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Expired => __('Expired'),
            self::Accepted => __('Accepted'),
            self::Revoked => __('Revoked'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-blue-lt',
            self::Expired => 'bg-yellow-lt',
            self::Accepted => 'bg-green-lt',
            self::Revoked => 'bg-secondary-lt',
        };
    }
}
