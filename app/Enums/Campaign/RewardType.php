<?php

namespace App\Enums\Campaign;

/** SRS §07.6 campaign_rewards.reward_type (ADR-0018 §1, §10). */
enum RewardType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';
    case FreeItem = 'free_item';
    case Bogo = 'bogo';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => __('Percentage off'),
            self::Fixed => __('Amount off'),
            self::FreeItem => __('Free item'),
            self::Bogo => __('Buy one, get one free'),
        };
    }
}
