<?php

namespace App\Jobs\Campaign;

use App\Enums\Campaign\CouponStatus;
use App\Models\Campaign\Coupon;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Every five minutes (routes/console.php, ADR-0018 §12): marks claimed vouchers past their
 * expiry as expired, in batches. Redemption checks the expiry itself, so a late run never
 * lets an expired voucher through. The update re-checks the status, so a voucher redeemed in
 * the meantime is not touched. Spans restaurants deliberately: it changes only the status.
 */
class ExpireCouponsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function handle(): int
    {
        $expired = 0;
        $now = now();
        do {
            $ids = Coupon::acrossTenants()->where('status', CouponStatus::Claimed->value)->where('expires_at', '<=', $now)
                ->orderBy('id')->limit(500)->pluck('id');
            if ($ids->isNotEmpty()) {
                $expired += Coupon::acrossTenants()->whereIn('id', $ids)->where('status', CouponStatus::Claimed->value)
                    ->where('expires_at', '<=', $now)->update(['status' => CouponStatus::Expired->value, 'updated_at' => $now]);
            }
        } while ($ids->count() === 500);

        return $expired;
    }
}
