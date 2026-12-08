<?php

namespace App\Enums\Platform;

/** support_tickets.priority (ADR-0021 §16). */
enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Low'),
            self::Normal => __('Normal'),
            self::High => __('High'),
            self::Urgent => __('Urgent'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Low => 'bg-secondary-lt',
            self::Normal => 'bg-blue-lt',
            self::High => 'bg-orange-lt',
            self::Urgent => 'bg-red-lt',
        };
    }
}
