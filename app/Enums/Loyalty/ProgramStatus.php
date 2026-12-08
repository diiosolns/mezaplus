<?php

namespace App\Enums\Loyalty;

/**
 * Programme lifecycle (ADR-0020 §1, §15): draft → active ↔ paused → archived. Active and paused
 * programmes are "live" (one per restaurant). Paused: no earning, rewards can still be claimed.
 * Archived: nothing new; issued reward vouchers stay redeemable until they expire.
 */
enum ProgramStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Archived = 'archived';

    public function isLive(): bool
    {
        return $this === self::Active || $this === self::Paused;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Active => __('Active'),
            self::Paused => __('Paused'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary-lt',
            self::Active => 'bg-green-lt',
            self::Paused => 'bg-yellow-lt',
            self::Archived => 'bg-dark-lt',
        };
    }
}
