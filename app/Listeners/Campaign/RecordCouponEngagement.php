<?php

namespace App\Listeners\Campaign;

use App\Enums\Qr\EngagementEventType;
use App\Events\Campaign\CouponClaimed;
use App\Events\Campaign\CouponRedeemed;
use App\Models\Qr\EngagementEvent;
use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SRS §10 "CouponClaimed / CouponRedeemed → record claims, update reports" (ADR-0018 §18).
 * Writes coupon_claim and coupon_redeem engagement events. Never throws.
 */
final class RecordCouponEngagement
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(CouponClaimed|CouponRedeemed $event): void
    {
        try {
            $tenant = Tenant::query()->find($event->tenantId);
            if ($tenant === null) {
                return;
            }

            $this->context->run($tenant, function () use ($event): void {
                $row = new EngagementEvent;
                $row->forceFill([
                    'visitor_id' => $event->visitorId,
                    'customer_id' => $event->customerId,
                    'branch_id' => $event->branchId,
                    'event_type' => $event instanceof CouponClaimed ? EngagementEventType::CouponClaim : EngagementEventType::CouponRedeem,
                    'subject_type' => 'coupon',
                    'subject_id' => $event->couponId,
                    'occurred_at' => now(),
                ])->save();
            });
        } catch (Throwable $e) {
            Log::warning('campaign.coupon_engagement_failed', ['coupon_id' => $event->couponId, 'error' => $e->getMessage()]);
        }
    }
}
