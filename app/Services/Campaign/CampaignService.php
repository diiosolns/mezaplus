<?php

namespace App\Services\Campaign;

use App\Enums\Campaign\CampaignAudience;
use App\Enums\Campaign\CampaignStatus;
use App\Enums\Campaign\OfferType;
use App\Enums\Campaign\RewardType;
use App\Enums\Campaign\RuleType;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Restaurant\MediaPurpose;
use App\Enums\Tenancy\BranchStatus;
use App\Events\Campaign\CampaignPublished;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\CampaignReward;
use App\Models\Campaign\CampaignRule;
use App\Models\Campaign\CampaignSchedule;
use App\Models\Campaign\Coupon;
use App\Models\Media\MediaAsset;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Media\MediaService;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 CampaignService: the campaign lifecycle (ADR-0018 §1–4, §12, §15).
 *
 * - draft → (publish) scheduled or active → paused ↔ active → ended → archived. A draft can
 *   also be archived. Only drafts change freely; once vouchers exist the reward, rules,
 *   branches, items, schedule and voucher validity are fixed, while texts, the end date and
 *   the quota (raise only) stay editable.
 * - Publishing and resuming reserve a place under campaigns.limit (scheduled, active and paused
 *   campaigns count) under the restaurant row lock. Lock order everywhere: restaurant →
 *   campaign → campaign_limits → coupon.
 * - Offers that need verified customers, and any text asking for a review or rating, cannot
 *   be published.
 */
class CampaignService
{
    public const LIMIT = 'campaigns.limit';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly MediaService $media,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $actor): Campaign
    {
        $tenant = $this->context->tenantOrFail('create campaign');
        $input = CampaignInput::from($data, $tenant->timezone);

        return DB::transaction(function () use ($input, $actor): Campaign {
            $campaign = new Campaign;
            $campaign->forceFill([
                'status' => CampaignStatus::Draft,
                'created_by' => $actor->id,
            ]);
            $this->fill($campaign, $input);
            $campaign->save();
            $this->writeSettings($campaign, $input);

            $this->audit->record('campaign.created', $campaign, ['name' => $campaign->name, 'offer_type' => $input->offerType->value, 'reward_type' => $input->rewardType->value], actor: $actor);

            return $campaign;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Campaign $campaign, array $data, User $actor): Campaign
    {
        $tenant = $this->context->tenantOrFail('update campaign');
        $input = CampaignInput::from($data, $tenant->timezone);

        return DB::transaction(function () use ($campaign, $input, $actor): Campaign {
            $locked = $this->lock($campaign);
            if (in_array($locked->status, [CampaignStatus::Ended, CampaignStatus::Archived], true)) {
                throw new CampaignRuleViolation(__('An ended campaign cannot be changed.'), 'status');
            }

            $limits = CampaignLimit::query()->where('campaign_id', $locked->id)->lockForUpdate()->first();
            $claimed = (int) ($limits->claimed_count ?? 0);
            $redeemed = (int) ($limits->redeemed_count ?? 0);
            $hasVouchers = $claimed > 0 || Coupon::query()->where('campaign_id', $locked->id)->exists();

            if ($locked->status !== CampaignStatus::Draft && $hasVouchers && $input->lockedSettings() !== $this->currentSettings($locked)) {
                throw new CampaignRuleViolation(__('Vouchers have been claimed: the reward, rules, branches, items, times and voucher validity can no longer change.'), 'locked');
            }
            if ($input->maxClaims !== null && $input->maxClaims < $claimed) {
                throw new CampaignRuleViolation(__('The quota cannot be lower than the :count vouchers already claimed.', ['count' => $claimed]), 'max_claims');
            }
            if ($input->maxRedemptions !== null && $input->maxRedemptions < $redeemed) {
                throw new CampaignRuleViolation(__('The redemption limit cannot be lower than the :count redemptions already made.', ['count' => $redeemed]), 'max_redemptions');
            }
            if ($locked->status->isPublished() && $input->startsAt === null) {
                throw new CampaignRuleViolation(__('Set the start date.'), 'starts_at');
            }
            if ($locked->status->isPublished() && $locked->status !== CampaignStatus::Scheduled && $input->startsAt->utc()->format('Y-m-d H:i') !== $locked->starts_at?->utc()->format('Y-m-d H:i')) {
                throw new CampaignRuleViolation(__('The start of a running campaign cannot change.'), 'starts_at');
            }

            $this->fill($locked, $input);
            $locked->save();
            $this->writeSettings($locked, $input);

            if ($locked->status->isPublished()) {
                $this->assertPublishable($locked->refresh(), now());
                CampaignPublished::dispatch($locked->tenant_id, $locked->id, 'updated');
            }

            $this->audit->record('campaign.updated', $locked, ['name' => $locked->name, 'status' => $locked->status->value], actor: $actor);

            return $locked;
        });
    }

    public function publish(Campaign $campaign, User $actor): Campaign
    {
        $tenant = $this->context->tenantOrFail('publish campaign');

        return DB::transaction(function () use ($tenant, $campaign, $actor): Campaign {
            if (Campaign::query()->whereKey($campaign->id)->value('status') !== CampaignStatus::Draft) {
                throw new CampaignRuleViolation(__('Only a draft can be published.'), 'status');
            }

            $this->features->reserve($tenant, self::LIMIT);
            $locked = $this->lock($campaign);
            if ($locked->status !== CampaignStatus::Draft) {
                throw new CampaignRuleViolation(__('Only a draft can be published.'), 'status');
            }

            $now = now();
            $this->assertPublishable($locked, $now);
            $starts = $locked->starts_at ?? $now->copy()->startOfMinute();
            $locked->forceFill([
                'starts_at' => $starts,
                'status' => $starts->gt($now) ? CampaignStatus::Scheduled : CampaignStatus::Active,
                'published_at' => $now,
            ])->save();

            $this->audit->record('campaign.published', $locked, ['name' => $locked->name, 'status' => $locked->status->value], actor: $actor);
            CampaignPublished::dispatch($locked->tenant_id, $locked->id, 'published');

            return $locked;
        });
    }

    /** Stops new claims; vouchers already claimed stay usable until they expire (ADR-0018 §12). */
    public function pause(Campaign $campaign, User $actor): Campaign
    {
        return $this->transition($campaign, $actor, [CampaignStatus::Active, CampaignStatus::Scheduled], CampaignStatus::Paused, 'paused', ['paused_at' => now()]);
    }

    public function resume(Campaign $campaign, User $actor): Campaign
    {
        $tenant = $this->context->tenantOrFail('resume campaign');

        return DB::transaction(function () use ($tenant, $campaign, $actor): Campaign {
            // Paused campaigns already hold a place; reserving 0 still refuses a restricted
            // subscription or a plan that now has fewer places than campaigns.
            $this->features->reserve($tenant, self::LIMIT, 0);
            $locked = $this->lock($campaign);
            if ($locked->status !== CampaignStatus::Paused) {
                throw new CampaignRuleViolation(__('Only a paused campaign can be resumed.'), 'status');
            }
            $now = now();
            if ($locked->ends_at !== null && $locked->ends_at->lte($now)) {
                throw new CampaignRuleViolation(__('This campaign has passed its end date.'), 'status');
            }
            $this->assertPublishable($locked, $now);
            $locked->forceFill([
                'status' => $locked->starts_at !== null && $locked->starts_at->gt($now) ? CampaignStatus::Scheduled : CampaignStatus::Active,
                'paused_at' => null,
            ])->save();

            $this->audit->record('campaign.resumed', $locked, ['name' => $locked->name], actor: $actor);
            CampaignPublished::dispatch($locked->tenant_id, $locked->id, 'resumed');

            return $locked;
        });
    }

    /** Ends early: no more claims; claimed vouchers stay valid until they expire. Frees the plan place. */
    public function end(Campaign $campaign, User $actor): Campaign
    {
        return $this->transition($campaign, $actor, [CampaignStatus::Scheduled, CampaignStatus::Active, CampaignStatus::Paused], CampaignStatus::Ended, 'ended', ['ended_at' => now()]);
    }

    public function archive(Campaign $campaign, User $actor): Campaign
    {
        return $this->transition($campaign, $actor, [CampaignStatus::Draft, CampaignStatus::Ended], CampaignStatus::Archived, 'archived', ['archived_at' => now()]);
    }

    public function setBanner(Campaign $campaign, UploadedFile $file, User $actor): Campaign
    {
        $this->context->tenantOrFail('campaign banner');
        $this->assertEditable($campaign);
        $asset = $this->media->store($file, MediaPurpose::CampaignBanner, $actor, $campaign->title);

        $old = DB::transaction(function () use ($campaign, $asset, $actor): ?int {
            $locked = $this->lock($campaign);
            $this->assertEditable($locked);
            $old = $locked->banner_id;
            $locked->forceFill(['banner_id' => $asset->id])->save();
            $this->audit->record('campaign.banner_changed', $locked, ['name' => $locked->name], actor: $actor);

            return $old;
        });

        $this->deleteAsset($old, $actor);

        return $campaign->refresh();
    }

    public function removeBanner(Campaign $campaign, User $actor): Campaign
    {
        $this->context->tenantOrFail('campaign banner');
        $old = DB::transaction(function () use ($campaign, $actor): ?int {
            $locked = $this->lock($campaign);
            $this->assertEditable($locked);
            $old = $locked->banner_id;
            $locked->forceFill(['banner_id' => null])->save();
            $this->audit->record('campaign.banner_removed', $locked, ['name' => $locked->name], actor: $actor);

            return $old;
        });

        $this->deleteAsset($old, $actor);

        return $campaign->refresh();
    }

    /**
     * Scheduled → active once the start passes; scheduled, active or paused → ended once the
     * end passes (ADR-0018 §12). Run every minute by ProcessCampaignSchedulesJob for every
     * restaurant; the public pages and services also check the dates themselves.
     *
     * @return array{activated: int, ended: int}
     */
    public function processSchedules(Tenant $tenant, ?CarbonInterface $at = null): array
    {
        $at ??= now();

        return $this->context->run($tenant, function () use ($at): array {
            $activated = 0;
            $ended = 0;

            $due = Campaign::query()->whereIn('status', CampaignStatus::countedValues())
                ->whereNotNull('ends_at')->where('ends_at', '<=', $at)->pluck('id');
            foreach ($due as $id) {
                DB::transaction(function () use ($id, $at, &$ended): void {
                    $locked = Campaign::query()->whereKey($id)->lockForUpdate()->first();
                    if ($locked !== null && $locked->status->isPublished() && $locked->ends_at?->lte($at)) {
                        $locked->forceFill(['status' => CampaignStatus::Ended, 'ended_at' => $at])->save();
                        $this->audit->record('campaign.ended', $locked, ['name' => $locked->name, 'reason' => 'end_date'], actor: null);
                        CampaignPublished::dispatch($locked->tenant_id, $locked->id, 'ended');
                        $ended++;
                    }
                });
            }

            $starting = Campaign::query()->where('status', CampaignStatus::Scheduled->value)->where('starts_at', '<=', $at)->pluck('id');
            foreach ($starting as $id) {
                DB::transaction(function () use ($id, $at, &$activated): void {
                    $locked = Campaign::query()->whereKey($id)->lockForUpdate()->first();
                    if ($locked !== null && $locked->status === CampaignStatus::Scheduled && $locked->starts_at?->lte($at)) {
                        $locked->forceFill(['status' => CampaignStatus::Active])->save();
                        CampaignPublished::dispatch($locked->tenant_id, $locked->id, 'started');
                        $activated++;
                    }
                });
            }

            return ['activated' => $activated, 'ended' => $ended];
        });
    }

    /**
     * Everything that stops a campaign being published, as messages (empty = publishable).
     *
     * @return array<string, string> field => message
     */
    public function problems(Campaign $campaign, ?CarbonInterface $at = null): array
    {
        $at ??= now();
        $campaign->loadMissing(['reward', 'rules', 'branches', 'schedules', 'limits', 'menuItems', 'categories']);
        $problems = [];

        if (! $campaign->offer_type->isEnabled()) {
            $problems['offer_type'] = __('This kind of offer is not available yet.');
        }
        if ($campaign->offer_type->isPersonal() && $campaign->audience !== CampaignAudience::Verified) {
            $problems['audience'] = __('This kind of offer is only for verified customers.');
        }
        if (($word = ReviewWording::found($campaign->title, $campaign->description, $campaign->terms)) !== null) {
            $problems['title'] = __('Offers cannot ask for reviews or ratings (found “:word”). Remove it from the title, description and terms.', ['word' => $word]);
        }
        if ($campaign->reward === null) {
            $problems['reward_type'] = __('Choose the reward.');
        } elseif ($campaign->reward->reward_type === RewardType::FreeItem
            && MenuItem::query()->whereKey($campaign->reward->reward_item_id)->value('status') !== MenuItemStatus::Active) {
            $problems['reward_item'] = __('The free item is not active.');
        } elseif ($campaign->reward->reward_type === RewardType::Bogo && $campaign->menuItems->isEmpty() && $campaign->categories->isEmpty()) {
            $problems['items'] = __('Choose the items or categories the buy-one-get-one offer applies to.');
        }
        $branches = $campaign->branches;
        if ($branches->isEmpty()) {
            $problems['branches'] = __('Choose at least one branch.');
        } elseif ($branches->contains(fn (Branch $b): bool => $b->status !== BranchStatus::Active)) {
            $problems['branches'] = __('Every chosen branch must be active.');
        }
        if ($campaign->ends_at === null) {
            $problems['ends_at'] = __('Set an end date.');
        } elseif ($campaign->ends_at->lte($at)) {
            $problems['ends_at'] = __('The end date has passed.');
        }
        if ($campaign->limits?->max_claims === null) {
            $problems['max_claims'] = __('Set how many vouchers can be claimed.');
        }
        if ($campaign->offer_type === OfferType::HappyHour && $campaign->schedules->isEmpty()) {
            $problems['schedules'] = __('A happy hour needs at least one day and time window.');
        }
        if ($campaign->rule(RuleType::MinEligibleQuantity->value) !== null && $campaign->menuItems->isEmpty() && $campaign->categories->isEmpty()) {
            $problems['min_eligible_quantity'] = __('A minimum number of items needs the items or categories it counts.');
        }
        if ($campaign->offer_type === OfferType::Spending && $campaign->rule(RuleType::MinSpend->value) === null) {
            $problems['min_spend'] = __('A spending offer needs a minimum spend.');
        }

        return $problems;
    }

    private function assertPublishable(Campaign $campaign, CarbonInterface $at): void
    {
        $problems = $this->problems($campaign->unsetRelations(), $at);
        if ($problems !== []) {
            throw new CampaignRuleViolation(reset($problems), (string) array_key_first($problems));
        }
    }

    private function assertEditable(Campaign $campaign): void
    {
        if (in_array($campaign->status, [CampaignStatus::Ended, CampaignStatus::Archived], true)) {
            throw new CampaignRuleViolation(__('An ended campaign cannot be changed.'), 'status');
        }
    }

    /**
     * @param  list<CampaignStatus>  $from
     * @param  array<string, mixed>  $extra
     */
    private function transition(Campaign $campaign, User $actor, array $from, CampaignStatus $to, string $action, array $extra): Campaign
    {
        $this->context->tenantOrFail('campaign '.$action);

        return DB::transaction(function () use ($campaign, $actor, $from, $to, $action, $extra): Campaign {
            $locked = $this->lock($campaign);
            if (! in_array($locked->status, $from, true)) {
                throw new CampaignRuleViolation(__('This change is not possible in the campaign\'s current state.'), 'status');
            }
            $locked->forceFill(['status' => $to] + $extra)->save();
            $this->audit->record('campaign.'.$action, $locked, ['name' => $locked->name], actor: $actor);
            CampaignPublished::dispatch($locked->tenant_id, $locked->id, $action);

            return $locked;
        });
    }

    private function lock(Campaign $campaign): Campaign
    {
        return Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
    }

    private function fill(Campaign $campaign, CampaignInput $input): void
    {
        $campaign->forceFill([
            'name' => $input->name,
            'title' => $input->title,
            'description' => $input->description,
            'terms' => $input->terms,
            'offer_type' => $input->offerType,
            'audience' => $input->audience,
            'priority' => $input->priority,
            'starts_at' => $input->startsAt,
            'ends_at' => $input->endsAt,
            'is_stackable' => $input->isStackable,
            'voucher_validity_minutes' => $input->voucherValidityMinutes,
        ]);
    }

    private function writeSettings(Campaign $campaign, CampaignInput $input): void
    {
        $reward = CampaignReward::query()->where('campaign_id', $campaign->id)->first() ?? new CampaignReward;
        $reward->forceFill([
            'campaign_id' => $campaign->id,
            'reward_type' => $input->rewardType,
            'discount_value' => $input->discountValue,
            'max_discount_amount' => $input->maxDiscountAmount,
            'reward_item_id' => $input->rewardItemId,
            'quantity' => 1,
        ])->save();

        CampaignRule::query()->where('campaign_id', $campaign->id)->delete();
        foreach ([RuleType::MinSpend->value => $input->minSpend, RuleType::MinEligibleQuantity->value => $input->minEligibleQuantity] as $type => $value) {
            if ($value !== null) {
                $rule = new CampaignRule;
                $rule->forceFill(['campaign_id' => $campaign->id, 'rule_type' => $type, 'operator' => 'gte', 'rule_value' => (string) $value])->save();
            }
        }

        $pivot = fn (array $ids): array => array_fill_keys($ids, ['tenant_id' => $campaign->tenant_id]);
        $campaign->branches()->sync($pivot($input->branchIds));
        $campaign->menuItems()->sync($pivot($input->itemIds));
        $campaign->categories()->sync($pivot($input->categoryIds));

        CampaignSchedule::query()->where('campaign_id', $campaign->id)->delete();
        foreach ($input->schedules as $window) {
            $row = new CampaignSchedule;
            $row->forceFill(['campaign_id' => $campaign->id, 'day_of_week' => $window['day'], 'starts_at' => $window['starts_at'], 'ends_at' => $window['ends_at']])->save();
        }

        $limits = CampaignLimit::query()->where('campaign_id', $campaign->id)->first() ?? new CampaignLimit;
        $limits->forceFill([
            'campaign_id' => $campaign->id,
            'max_claims' => $input->maxClaims,
            'max_redemptions' => $input->maxRedemptions,
            'per_customer_limit' => $input->perCustomerLimit, // ADR-0019 §13
        ])->save();
    }

    /**
     * The stored counterpart of CampaignInput::lockedSettings().
     *
     * @return array<string, mixed>
     */
    private function currentSettings(Campaign $campaign): array
    {
        $campaign->unsetRelations()->load(['reward', 'rules', 'schedules']);
        $ids = fn (string $table, string $column): array => DB::table($table)->where('campaign_id', $campaign->id)->orderBy($column)->pluck($column)->map(fn ($id): int => (int) $id)->all();
        $schedules = $campaign->schedules->map(fn (CampaignSchedule $s): array => [
            'day' => $s->day_of_week, 'starts_at' => substr($s->starts_at, 0, 5), 'ends_at' => substr($s->ends_at, 0, 5),
        ])->all();
        sort($schedules);
        $quantity = $campaign->rule(RuleType::MinEligibleQuantity->value);
        $perCustomer = $campaign->limits()->value('per_customer_limit');

        return [
            'offer_type' => $campaign->offer_type->value,
            'audience' => $campaign->audience->value,
            'reward_type' => $campaign->reward?->reward_type->value,
            'discount_value' => $campaign->reward?->discount_value,
            'max_discount_amount' => $campaign->reward?->max_discount_amount,
            'reward_item_id' => $campaign->reward?->reward_item_id,
            'min_spend' => $campaign->rule(RuleType::MinSpend->value),
            'min_eligible_quantity' => $quantity === null ? null : (int) $quantity,
            'starts_at' => $campaign->starts_at?->utc()->format('Y-m-d H:i'),
            'branches' => $ids('campaign_branches', 'branch_id'),
            'items' => $ids('campaign_menu_items', 'menu_item_id'),
            'categories' => $ids('campaign_categories', 'category_id'),
            'schedules' => $schedules,
            'voucher_validity_minutes' => $campaign->voucher_validity_minutes,
            'is_stackable' => $campaign->is_stackable,
            'per_customer_limit' => $perCustomer === null ? null : (int) $perCustomer,
        ];
    }

    private function deleteAsset(?int $id, User $actor): void
    {
        $asset = $id !== null ? MediaAsset::query()->find($id) : null;
        if ($asset !== null) {
            $this->media->delete($asset, $actor);
        }
    }
}
