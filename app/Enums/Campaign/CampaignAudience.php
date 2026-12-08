<?php

namespace App\Enums\Campaign;

/**
 * Who may claim (ADR-0018 §2, §5). Only "anyone" offers can be claimed anonymously; offers for
 * verified customers wait for Phase 09 identity and are refused until then.
 */
enum CampaignAudience: string
{
    case Anyone = 'anyone';
    case Verified = 'verified';

    public function isEnabled(): bool
    {
        return $this === self::Anyone;
    }

    public function label(): string
    {
        return match ($this) {
            self::Anyone => __('Anyone'),
            self::Verified => __('Verified customers'),
        };
    }
}
