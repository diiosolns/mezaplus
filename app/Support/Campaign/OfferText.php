<?php

namespace App\Support\Campaign;

use App\Enums\Campaign\RewardType;
use App\Enums\Campaign\RuleType;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignSchedule;
use App\Support\Money;
use Illuminate\Support\Carbon;

/** Human wording of an offer's reward, conditions and times, shared by staff and customer pages. */
final class OfferText
{
    public static function reward(Campaign $campaign): string
    {
        $reward = $campaign->reward;
        if ($reward === null) {
            return __('No reward yet');
        }

        return match ($reward->reward_type) {
            RewardType::Percentage => $reward->max_discount_amount !== null
                ? __(':percent% off (up to :max)', ['percent' => self::percent((string) $reward->discount_value), 'max' => Money::format((string) $reward->max_discount_amount)])
                : __(':percent% off', ['percent' => self::percent((string) $reward->discount_value)]),
            RewardType::Fixed => __(':amount off', ['amount' => Money::format((string) $reward->discount_value)]),
            RewardType::FreeItem => __('Free :item', ['item' => $reward->rewardItem?->name ?? __('item')]),
            RewardType::Bogo => __('Buy one, get one free'),
        };
    }

    /** @return list<string> */
    public static function conditions(Campaign $campaign): array
    {
        $lines = [];
        if (($min = $campaign->rule(RuleType::MinSpend->value)) !== null) {
            $lines[] = __('Minimum spend :amount', ['amount' => Money::format($min)]);
        }
        if (($quantity = $campaign->rule(RuleType::MinEligibleQuantity->value)) !== null) {
            $lines[] = trans_choice('Buy at least :count eligible item|Buy at least :count eligible items', (int) $quantity);
        }
        $items = $campaign->relationLoaded('menuItems') ? $campaign->menuItems->pluck('name')->all() : [];
        $categories = $campaign->relationLoaded('categories') ? $campaign->categories->pluck('name')->all() : [];
        if ($items !== [] || $categories !== []) {
            $lines[] = __('On: :list', ['list' => implode(', ', array_merge($categories, $items))]);
        }
        if (! $campaign->is_stackable) {
            $lines[] = __('Cannot be combined with other vouchers');
        }

        return $lines;
    }

    /** "Mon 17:00–19:00, Fri 17:00–19:00" or null for all day. */
    public static function schedule(Campaign $campaign): ?string
    {
        if ($campaign->schedules->isEmpty()) {
            return null;
        }

        return $campaign->schedules->map(fn (CampaignSchedule $s): string => Carbon::create(2024, 1, $s->day_of_week)->translatedFormat('D')
            .' '.substr($s->starts_at, 0, 5).'–'.substr($s->ends_at, 0, 5))->implode(', ');
    }

    public static function validity(int $minutes): string
    {
        return match (true) {
            $minutes % 1440 === 0 => trans_choice(':count day|:count days', intdiv($minutes, 1440)),
            $minutes % 60 === 0 => trans_choice(':count hour|:count hours', intdiv($minutes, 60)),
            default => trans_choice(':count minute|:count minutes', $minutes),
        };
    }

    private static function percent(string $value): string
    {
        return rtrim(rtrim($value, '0'), '.');
    }
}
