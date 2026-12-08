<?php

namespace App\Enums\Platform;

/** support_tickets.status (ADR-0021 §16). A closed ticket can be reopened by a new restaurant message. */
enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case WaitingOnRestaurant = 'waiting_on_restaurant';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::InProgress => __('In progress'),
            self::WaitingOnRestaurant => __('Waiting for the restaurant'),
            self::Resolved => __('Resolved'),
            self::Closed => __('Closed'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => 'bg-blue-lt',
            self::InProgress => 'bg-yellow-lt',
            self::WaitingOnRestaurant => 'bg-orange-lt',
            self::Resolved => 'bg-green-lt',
            self::Closed => 'bg-dark-lt',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Resolved, self::Closed], true);
    }
}
