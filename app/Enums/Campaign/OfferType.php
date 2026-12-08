<?php

namespace App\Enums\Campaign;

/**
 * The occasion of an offer (SRS §05, ADR-0018 §1, ADR-0019 §14). The reward itself
 * (percentage, fixed, free item, buy-one-get-one) is a RewardType. Standard, happy hour and
 * spending offers are for anyone or for verified customers. Welcome, returning-customer,
 * birthday and exclusive offers are personal: verified customers only, shown only to those who
 * qualify and allow personal offers (marketing consent). Loyalty offers (Phase 10, ADR-0020
 * §17) are personal offers for members of the live loyalty programme; they cost no points.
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
        return true;
    }

    /** Personal offers: verified audience, marketing consent and an identity condition (ADR-0019 §14). */
    public function isPersonal(): bool
    {
        return in_array($this, [self::Welcome, self::Returning, self::Birthday, self::Exclusive, self::Loyalty], true);
    }

    /** Offers a customer can get only once (per year for birthdays). */
    public function isOncePerCustomer(): bool
    {
        return in_array($this, [self::Welcome, self::Birthday], true);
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
            self::Welcome => __('New verified customers, once, in their first :days days.', ['days' => (int) config('customers.offers.welcome_days', 30)]),
            self::Returning => __('Verified customers with at least one recorded visit.'),
            self::Birthday => __('Verified customers around their birthday, once a year.'),
            self::Exclusive => __('Only for verified customers who allow personal offers.'),
            self::Loyalty => __('Members of your loyalty programme who allow personal offers. Costs no points.'),
        };
    }
}
