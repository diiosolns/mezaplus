<?php

namespace App\Listeners\Loyalty;

use App\Enums\Qr\EngagementEventType;
use App\Events\Loyalty\LoyaltyPointsEarned;
use App\Events\Loyalty\LoyaltyRewardClaimed;
use App\Events\Loyalty\LoyaltyRewardRedeemed;
use App\Models\Qr\EngagementEvent;
use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SRS §10 "LoyaltyPointsEarned / LoyaltyRewardClaimed / LoyaltyRewardRedeemed → update
 * engagement, record fulfillment" (ADR-0020): writes loyalty_earn, reward_claim and
 * reward_redeem engagement events for Phase 11 reports. Never throws.
 */
final class RecordLoyaltyEngagement
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(LoyaltyPointsEarned|LoyaltyRewardClaimed|LoyaltyRewardRedeemed $event): void
    {
        try {
            $tenant = Tenant::query()->find($event->tenantId);
            if ($tenant === null) {
                return;
            }

            [$type, $subject] = match (true) {
                $event instanceof LoyaltyPointsEarned => [EngagementEventType::LoyaltyEarn, 'loyalty_transaction'],
                $event instanceof LoyaltyRewardClaimed => [EngagementEventType::RewardClaim, 'loyalty_reward_claim'],
                default => [EngagementEventType::RewardRedeem, 'loyalty_reward_claim'],
            };
            $this->context->run($tenant, function () use ($event, $type, $subject): void {
                $row = new EngagementEvent;
                $row->forceFill([
                    'customer_id' => $event->customerId,
                    'branch_id' => $event->branchId,
                    'event_type' => $type,
                    'subject_type' => $subject,
                    'subject_id' => $event->subjectId,
                    'occurred_at' => now(),
                ])->save();
            });
        } catch (Throwable $e) {
            Log::warning('loyalty.engagement_failed', ['subject_id' => $event->subjectId, 'error' => $e->getMessage()]);
        }
    }
}
