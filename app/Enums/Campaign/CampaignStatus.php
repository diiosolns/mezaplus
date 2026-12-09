<?php

namespace App\Enums\Campaign;

/**
 * SRS §05 campaign lifecycle (ADR-0018 §3): draft → scheduled or active → paused ↔ active →
 * ended → archived. Scheduled, active and paused campaigns count against campaigns.limit.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Paused = 'paused';
    case Ended = 'ended';
    case Archived = 'archived';

    /**
     * Statuses that hold a place under campaigns.limit.
     *
     * @return list<self>
     */
    public static function counted(): array
    {
        return [self::Scheduled, self::Active, self::Paused];
    }

    /** @return list<string> */
    public static function countedValues(): array
    {
        return array_map(fn (self $s): string => $s->value, self::counted());
    }

    /** Published and not yet over: vouchers may be claimed when the window is open. */
    public function isPublished(): bool
    {
        return in_array($this, [self::Scheduled, self::Active, self::Paused], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Scheduled => __('Scheduled'),
            self::Active => __('Active'),
            self::Paused => __('Paused'),
            self::Ended => __('Ended'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary-lt',
            self::Scheduled => 'bg-blue-lt',
            self::Active => 'bg-green-lt',
            self::Paused => 'bg-yellow-lt',
            self::Ended => 'bg-orange-lt',
            self::Archived => 'bg-dark-lt',
        };
    }
}
