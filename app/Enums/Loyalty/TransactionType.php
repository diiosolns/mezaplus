<?php

namespace App\Enums\Loyalty;

/**
 * Ledger entries (ADR-0020 §20). Credits create a lot; debits are allocated to lots.
 *
 * - earn: units for a verified visit (positive).
 * - bonus: welcome or birthday bonus at an earning visit (positive).
 * - adjust: staff correction with a reason (either sign).
 * - claim: units spent on a reward (negative).
 * - refund: units returned when a reward claim expires or is voided (positive).
 * - reverse: undoes an earn or bonus when its visit is reversed (negative).
 * - expire: unused units of a lot past its expiry (negative).
 * - forfeit: the balance of an erased customer (negative).
 */
enum TransactionType: string
{
    case Earn = 'earn';
    case Bonus = 'bonus';
    case Adjust = 'adjust';
    case Claim = 'claim';
    case Refund = 'refund';
    case Reverse = 'reverse';
    case Expire = 'expire';
    case Forfeit = 'forfeit';

    public function label(): string
    {
        return match ($this) {
            self::Earn => __('Earned'),
            self::Bonus => __('Bonus'),
            self::Adjust => __('Adjustment'),
            self::Claim => __('Reward claimed'),
            self::Refund => __('Reward refunded'),
            self::Reverse => __('Visit reversed'),
            self::Expire => __('Expired'),
            self::Forfeit => __('Account closed'),
        };
    }
}
