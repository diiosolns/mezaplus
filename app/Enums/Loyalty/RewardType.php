<?php

namespace App\Enums\Loyalty;

/** loyalty_rewards.reward_type (ADR-0020 §13). */
enum RewardType: string
{
    case FreeItem = 'free_item';
    case Fixed = 'fixed';
    case Percentage = 'percentage';

    public function label(): string
    {
        return match ($this) {
            self::FreeItem => __('Free item'),
            self::Fixed => __('Amount off'),
            self::Percentage => __('Percentage off'),
        };
    }
}
