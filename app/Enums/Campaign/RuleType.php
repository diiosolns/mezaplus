<?php

namespace App\Enums\Campaign;

/**
 * The only campaign rules there are (SRS §05 "approved rule operators", ADR-0018 §2). Each
 * rule has one allowed operator and a numeric value, evaluated in PHP; the database refuses
 * anything else (campaign_rules_allowlist_chk). Nothing executable is ever stored.
 */
enum RuleType: string
{
    case MinSpend = 'min_spend';
    case MinEligibleQuantity = 'min_eligible_quantity';

    public function operator(): string
    {
        return 'gte';
    }

    public function label(): string
    {
        return match ($this) {
            self::MinSpend => __('Minimum spend'),
            self::MinEligibleQuantity => __('Minimum number of eligible items'),
        };
    }
}
