<?php

namespace App\Jobs\Loyalty;

use App\Services\Loyalty\LoyaltyExpiryService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** SRS §13 ExpireRewardClaimsJob every 5 minutes (ADR-0020 §11): unused reward vouchers past their expiry, refunded. */
class ExpireRewardClaimsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(LoyaltyExpiryService $expiry): int
    {
        return $expiry->expireClaims();
    }
}
