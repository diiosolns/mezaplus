<?php

namespace App\DTOs\Loyalty;

use App\Models\Loyalty\LoyaltyRewardClaim;

/** A reward voucher; replayed when the same request was already handled. */
final class ClaimResult
{
    public function __construct(
        public readonly LoyaltyRewardClaim $claim,
        public readonly bool $replayed,
    ) {}
}
