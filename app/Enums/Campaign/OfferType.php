<?php

namespace App\Enums\Campaign;

/**
 * The occasion of an offer (SRS §05, ADR-0018 §1). The reward itself (percentage, fixed,
 * free item, buy-one-get-one) is a RewardType. Standard, happy hour and spending offers work
 * now; offers that depend on knowing the customer (welcome, returning, birthday, exclusive,
 * loyalty-linked) are shown but refused until verified customers exist (Phases 09–10).
 * Random rewards are not offered at all until a promotions compliance review.
 */
enum OfferType: string
{
    case Standard = 'standard';
    case HappyHour = 'happy_hour';
    case Spending = 'spending';
    case Welcome = 'welcome';
    case Returning = 'returning';
    case Birthday = 'birthday';
    case Exclusive = 'exclusive';
    case Loyalty = 'loyalty';

    public function isEnabled(): bool
    {
        return in_array($this, [self::Standard, self::HappyHour, self::Spending], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Standard => __('Standard offer'),
            self::HappyHour => __('Happy hour'),
            self::Spending => __('Spend and save'),
            self::Welcome => __('Welcome offer'),
            self::Returning => __('Returning customer'),
            self::Birthday => __('Birthday'),
            self::Exclusive => __('Exclusive coupon'),
            self::Loyalty => __('Loyalty reward'),
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Standard => __('Anyone can claim it while it runs.'),
            self::HappyHour => __('Only on the days and hours you choose.'),
            self::Spending => __('Needs a minimum spend.'),
            default => __('Needs verified customers (coming in a later update).'),
        };
    }
}
