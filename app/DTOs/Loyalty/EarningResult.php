<?php

namespace App\DTOs\Loyalty;

use App\Enums\Loyalty\UnitType;
use App\Models\Loyalty\LoyaltyAccount;

/** What a verified visit earned (ADR-0020 §4–6); units 0 with a reason when nothing was earned. */
final class EarningResult
{
    public function __construct(
        public readonly ?LoyaltyAccount $account,
        public readonly UnitType $unit,
        public readonly int $units,
        public readonly int $bonus,
        public readonly ?string $reason = null,
    ) {}

    public function total(): int
    {
        return $this->units + $this->bonus;
    }
}
