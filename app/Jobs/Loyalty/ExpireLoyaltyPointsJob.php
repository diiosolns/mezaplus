<?php

namespace App\Jobs\Loyalty;

use App\Services\Loyalty\LoyaltyExpiryService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** SRS §13 hourly ExpireLoyaltyPointsJob (ADR-0020 §8): unused units of lots past their expiry. */
class ExpireLoyaltyPointsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    /** @return array{accounts: int, lots: int} */
    public function handle(LoyaltyExpiryService $expiry): array
    {
        return $expiry->expireLots();
    }
}
