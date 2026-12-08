<?php

namespace App\Services\Campaign;

use App\Enums\Campaign\RewardType;
use App\Exceptions\Campaign\CouponRejected;
use App\Models\Campaign\CampaignReward;
use App\Support\Money;

/**
 * The discount of a redemption, computed by the server in integer cents (ADR-0018 §10):
 *
 * - percentage: of the eligible amount (the ticked items, or the whole purchase when the offer
 *   is not limited to items), rounded half up to the cent, capped by max_discount_amount;
 * - fixed: the amount, at most the eligible amount;
 * - free item: the item's price at the branch × the reward quantity;
 * - buy one get one: the cheapest ticked eligible item.
 *
 * The discount is never more than the purchase and must be above zero.
 */
final class DiscountCalculator
{
    /**
     * @param  list<array{unit_price: string, quantity: int, reward?: bool}>  $lines  ticked items
     */
    public static function discount(CampaignReward $reward, string $purchase, string $eligible, array $lines): string
    {
        $discount = match ($reward->reward_type) {
            RewardType::Percentage => self::capped(Money::percentOf($eligible, (string) $reward->discount_value), $reward->max_discount_amount),
            RewardType::Fixed => self::min((string) $reward->discount_value, $eligible),
            RewardType::FreeItem => self::freeItem($reward, $lines),
            RewardType::Bogo => self::bogo($lines),
        };

        $discount = self::min($discount, $purchase);
        if (Money::compare($discount, '0.00') <= 0) {
            throw new CouponRejected('no_discount', __('This purchase does not qualify for a discount.'));
        }

        return $discount;
    }

    /** @param  list<array{unit_price: string, quantity: int, reward?: bool}>  $lines */
    private static function freeItem(CampaignReward $reward, array $lines): string
    {
        foreach ($lines as $line) {
            if (($line['reward'] ?? false) && $line['quantity'] >= $reward->quantity) {
                return Money::multiply($line['unit_price'], $reward->quantity);
            }
        }

        throw new CouponRejected('items', __('Tick the free item on the receipt.'), 'items');
    }

    /** @param  list<array{unit_price: string, quantity: int}>  $lines */
    private static function bogo(array $lines): string
    {
        if (array_sum(array_column($lines, 'quantity')) < 2) {
            throw new CouponRejected('items', __('Buy one, get one needs at least two eligible items on the receipt.'), 'items');
        }

        $cheapest = null;
        foreach ($lines as $line) {
            if ($line['quantity'] > 0 && ($cheapest === null || Money::compare($line['unit_price'], $cheapest) < 0)) {
                $cheapest = $line['unit_price'];
            }
        }

        return (string) $cheapest;
    }

    private static function capped(string $amount, ?string $cap): string
    {
        return $cap === null ? $amount : self::min($amount, $cap);
    }

    private static function min(string $a, string $b): string
    {
        return Money::compare($a, $b) <= 0 ? Money::fromCents(Money::toCents($a)) : Money::fromCents(Money::toCents($b));
    }
}
