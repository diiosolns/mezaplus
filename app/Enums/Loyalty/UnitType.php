<?php

namespace App\Enums\Loyalty;

/** The unit a programme counts (ADR-0020 §1). */
enum UnitType: string
{
    case Points = 'points';
    case Stamps = 'stamps';

    public function balanceColumn(): string
    {
        return $this === self::Points ? 'points_balance' : 'stamps_balance';
    }

    /** "250 points" / "3 stamps" in the current language. */
    public function format(int $units): string
    {
        return $this === self::Points
            ? trans_choice(':count point|:count points', $units, ['count' => number_format($units)])
            : trans_choice(':count stamp|:count stamps', $units, ['count' => number_format($units)]);
    }

    public function label(): string
    {
        return $this === self::Points ? __('Points') : __('Stamps');
    }
}
