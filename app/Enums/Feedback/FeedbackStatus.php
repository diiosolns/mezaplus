<?php

namespace App\Enums\Feedback;

/** customer_feedback.status (ADR-0021 §10): new → read → responded; hidden (spam) and archived. */
enum FeedbackStatus: string
{
    case New = 'new';
    case Read = 'read';
    case Responded = 'responded';
    case Hidden = 'hidden';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::New => __('New'),
            self::Read => __('Read'),
            self::Responded => __('Responded'),
            self::Hidden => __('Hidden'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::New => 'bg-blue-lt',
            self::Read => 'bg-secondary-lt',
            self::Responded => 'bg-green-lt',
            self::Hidden => 'bg-red-lt',
            self::Archived => 'bg-dark-lt',
        };
    }
}
