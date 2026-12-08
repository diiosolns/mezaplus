<?php

namespace App\Enums\Campaign;

/**
 * Who may claim (ADR-0018 §2, §5; ADR-0019 §13–14). "anyone" offers can be claimed anonymously;
 * "verified" offers only by a customer signed in with a verified phone or email.
 */
enum CampaignAudience: string
{
    case Anyone = 'anyone';
    case Verified = 'verified';

    public function isEnabled(): bool
    {
        return true;
    }

    public function label(): string
    {
        return match ($this) {
            self::Anyone => __('Anyone'),
            self::Verified => __('Verified customers'),
        };
    }
}
