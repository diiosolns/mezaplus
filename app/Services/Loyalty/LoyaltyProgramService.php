<?php

namespace App\Services\Loyalty;

use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Loyalty\RewardStatus;
use App\Enums\Restaurant\MediaPurpose;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Loyalty\LoyaltyReward;
use App\Models\Media\MediaAsset;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Media\MediaService;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 LoyaltyProgramService: configure programmes and rewards (ADR-0020 §1–2, §13, §15–16).
 *
 * - One live (active or paused) programme per restaurant (unique key on live_marker).
 * - The programme type is fixed once anyone has joined; rates, bonuses, expiry and branches can
 *   change and apply to future earning only (lots keep the expiry they were given).
 * - Activating needs the plan feature for the type (loyalty.points.enabled or
 *   loyalty.visits.enabled) and at least one active branch.
 * - Lifecycle: draft → active ↔ paused → archived (draft can be archived too).
 *
 * Permission (loyalty.configure) is checked by the routes and LoyaltyPolicy.
 */
class LoyaltyProgramService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly MediaService $media,
    ) {}

    /** The live programme (active or paused) of the current restaurant. */
    public function live(): ?LoyaltyProgram
    {
        return LoyaltyProgram::query()->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value])->first();
    }

    /** Whether the plan allows any loyalty programme. */
    public function planAllows(Tenant $tenant): bool
    {
        return $this->features->enabled($tenant, 'loyalty.points.enabled') || $this->features->enabled($tenant, 'loyalty.visits.enabled');
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws LoyaltyRejected
     */
    public function save(?LoyaltyProgram $program, array $data, User $actor): LoyaltyProgram
    {
        $tenant = $this->context->tenantOrFail('save loyalty programme');
        $input = LoyaltyInput::program($data);

        return DB::transaction(function () use ($program, $input, $actor, $tenant): LoyaltyProgram {
            if ($program !== null) {
                $program = LoyaltyProgram::query()->whereKey($program->id)->lockForUpdate()->firstOrFail();
                if ($program->status === ProgramStatus::Archived) {
                    throw new LoyaltyRejected('status', __('An archived programme cannot be changed.'), 'status');
                }
                if ($program->program_type !== $input['program_type'] && LoyaltyAccount::query()->where('program_id', $program->id)->exists()) {
                    throw new LoyaltyRejected('locked', __('Customers have joined: the programme type can no longer change.'), 'program_type');
                }
            } else {
                $program = new LoyaltyProgram;
                $program->forceFill(['created_by' => $actor->id, 'status' => ProgramStatus::Draft]);
            }
            if (! $this->features->enabled($tenant, $input['program_type']->feature())) {
                throw new LoyaltyRejected('plan', __('Your plan does not include this kind of programme.'), 'program_type');
            }
            if ($program->status->isLive() && $input['branch_ids'] === []) {
                throw new LoyaltyRejected('invalid', __('Choose at least one branch.'), 'branches');
            }

            $created = ! $program->exists;
            $program->forceFill([
                'name' => $input['name'],
                'description' => $input['description'],
                'program_type' => $input['program_type'],
                'earning_rate' => $input['earning_rate'],
                'spend_unit' => $input['spend_unit'],
                'min_spend' => $input['min_spend'],
                'welcome_bonus' => $input['welcome_bonus'],
                'birthday_bonus' => $input['birthday_bonus'],
                'expiry_days' => $input['expiry_days'],
            ])->save();
            $program->branches()->sync(array_fill_keys($input['branch_ids'], ['tenant_id' => $tenant->id]));

            $this->audit->record($created ? 'loyalty.program_created' : 'loyalty.program_updated', $program, [
                'name' => $program->name, 'type' => $program->program_type->value, 'rate' => $program->earning_rate,
                'spend_unit' => $program->spend_unit, 'min_spend' => $program->min_spend, 'expiry_days' => $program->expiry_days,
                'welcome_bonus' => $program->welcome_bonus, 'birthday_bonus' => $program->birthday_bonus, 'branches' => count($input['branch_ids']),
            ], actor: $actor);

            return $program;
        });
    }

    /** @throws LoyaltyRejected */
    public function activate(LoyaltyProgram $program, User $actor): LoyaltyProgram
    {
        $tenant = $this->context->tenantOrFail('activate loyalty programme');
        try {
            return $this->transition($program, $actor, [ProgramStatus::Draft], ProgramStatus::Active, 'activated', function (LoyaltyProgram $locked) use ($tenant): array {
                if (! $this->features->enabled($tenant, $locked->program_type->feature())) {
                    throw new LoyaltyRejected('plan', __('Your plan does not include this kind of programme.'), 'program_type');
                }
                if (! $locked->branches()->where('branches.status', BranchStatus::Active->value)->exists()) {
                    throw new LoyaltyRejected('invalid', __('Choose at least one active branch first.'), 'branches');
                }

                return ['activated_at' => now(), 'paused_at' => null];
            });
        } catch (UniqueConstraintViolationException) {
            throw new LoyaltyRejected('live', __('Another programme is running. Archive it first.'), 'status');
        }
    }

    public function pause(LoyaltyProgram $program, User $actor): LoyaltyProgram
    {
        return $this->transition($program, $actor, [ProgramStatus::Active], ProgramStatus::Paused, 'paused', fn (): array => ['paused_at' => now()]);
    }

    public function resume(LoyaltyProgram $program, User $actor): LoyaltyProgram
    {
        $tenant = $this->context->tenantOrFail('resume loyalty programme');

        return $this->transition($program, $actor, [ProgramStatus::Paused], ProgramStatus::Active, 'resumed', function (LoyaltyProgram $locked) use ($tenant): array {
            if (! $this->features->enabled($tenant, $locked->program_type->feature())) {
                throw new LoyaltyRejected('plan', __('Your plan does not include this kind of programme.'), 'program_type');
            }

            return ['paused_at' => null];
        });
    }

    public function archive(LoyaltyProgram $program, User $actor): LoyaltyProgram
    {
        return $this->transition($program, $actor, [ProgramStatus::Draft, ProgramStatus::Active, ProgramStatus::Paused], ProgramStatus::Archived, 'archived', fn (): array => ['archived_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws LoyaltyRejected
     */
    public function saveReward(LoyaltyProgram $program, ?LoyaltyReward $reward, array $data, User $actor): LoyaltyReward
    {
        $this->context->tenantOrFail('save loyalty reward');
        $input = LoyaltyInput::reward($data);
        if ($program->status === ProgramStatus::Archived) {
            throw new LoyaltyRejected('status', __('An archived programme cannot be changed.'), 'status');
        }

        return DB::transaction(function () use ($program, $reward, $input, $actor): LoyaltyReward {
            if ($reward !== null) {
                $reward = LoyaltyReward::query()->whereKey($reward->id)->where('program_id', $program->id)->lockForUpdate()->firstOrFail();
                if ($input['stock_limit'] !== null && $input['stock_limit'] < $reward->claimed_count) {
                    throw new LoyaltyRejected('invalid', __('The stock cannot be lower than the :count rewards already claimed.', ['count' => $reward->claimed_count]), 'stock_limit');
                }
            } else {
                $reward = new LoyaltyReward;
                $reward->forceFill(['program_id' => $program->id, 'status' => RewardStatus::Active]);
            }
            $created = ! $reward->exists;
            $reward->forceFill([
                'name' => $input['name'],
                'description' => $input['description'],
                'required_units' => $input['required_units'],
                'reward_type' => $input['reward_type'],
                'reward_value' => $input['reward_value'],
                'max_discount_amount' => $input['max_discount_amount'],
                'reward_item_id' => $input['reward_item_id'],
                'stock_limit' => $input['stock_limit'],
                'per_customer_limit' => $input['per_customer_limit'],
                'validity_days' => $input['validity_days'],
                'sort_order' => $input['sort_order'],
            ])->save();
            $this->audit->record($created ? 'loyalty.reward_created' : 'loyalty.reward_updated', $reward, [
                'name' => $reward->name, 'units' => $reward->required_units, 'type' => $reward->reward_type->value,
                'value' => $reward->reward_value, 'stock' => $reward->stock_limit,
            ], actor: $actor);

            return $reward;
        });
    }

    public function setRewardStatus(LoyaltyReward $reward, RewardStatus $status, User $actor): LoyaltyReward
    {
        $this->context->tenantOrFail('loyalty reward status');

        return DB::transaction(function () use ($reward, $status, $actor): LoyaltyReward {
            $locked = LoyaltyReward::query()->whereKey($reward->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === RewardStatus::Archived) {
                throw new LoyaltyRejected('status', __('An archived reward cannot be changed.'), 'status');
            }
            $locked->forceFill(['status' => $status])->save();
            $this->audit->record('loyalty.reward_'.$status->value, $locked, ['name' => $locked->name], actor: $actor);

            return $locked;
        });
    }

    public function setRewardImage(LoyaltyReward $reward, UploadedFile $file, User $actor): LoyaltyReward
    {
        $this->context->tenantOrFail('loyalty reward image');
        $asset = $this->media->store($file, MediaPurpose::LoyaltyReward, $actor, $reward->name);
        $old = DB::transaction(function () use ($reward, $asset, $actor): ?int {
            $locked = LoyaltyReward::query()->whereKey($reward->id)->lockForUpdate()->firstOrFail();
            $old = $locked->image_id;
            $locked->forceFill(['image_id' => $asset->id])->save();
            $this->audit->record('loyalty.reward_image_changed', $locked, ['name' => $locked->name], actor: $actor);

            return $old;
        });
        $this->deleteAsset($old, $actor);

        return $reward->refresh();
    }

    public function removeRewardImage(LoyaltyReward $reward, User $actor): LoyaltyReward
    {
        $this->context->tenantOrFail('loyalty reward image');
        $old = DB::transaction(function () use ($reward, $actor): ?int {
            $locked = LoyaltyReward::query()->whereKey($reward->id)->lockForUpdate()->firstOrFail();
            $old = $locked->image_id;
            $locked->forceFill(['image_id' => null])->save();
            $this->audit->record('loyalty.reward_image_removed', $locked, ['name' => $locked->name], actor: $actor);

            return $old;
        });
        $this->deleteAsset($old, $actor);

        return $reward->refresh();
    }

    /**
     * @param  list<ProgramStatus>  $from
     * @param  \Closure(LoyaltyProgram): array<string, mixed>  $extra
     */
    private function transition(LoyaltyProgram $program, User $actor, array $from, ProgramStatus $to, string $action, \Closure $extra): LoyaltyProgram
    {
        $this->context->tenantOrFail('loyalty programme '.$action);

        return DB::transaction(function () use ($program, $actor, $from, $to, $action, $extra): LoyaltyProgram {
            $locked = LoyaltyProgram::query()->whereKey($program->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) {
                throw new LoyaltyRejected('status', __('This change is not possible in the programme\'s current state.'), 'status');
            }
            $locked->forceFill(['status' => $to] + $extra($locked))->save();
            $this->audit->record('loyalty.program_'.$action, $locked, ['name' => $locked->name], actor: $actor);

            return $locked;
        });
    }

    private function deleteAsset(?int $id, User $actor): void
    {
        $asset = $id !== null ? MediaAsset::query()->find($id) : null;
        if ($asset !== null) {
            $this->media->delete($asset, $actor);
        }
    }
}
