<?php

namespace App\Services\Tenancy;

use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Access\BranchProtected;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Branch management (SRS §07.3): details and location here; hours in BranchHoursService and
 * tables in TableService (Phase 05). Callers authorize (branches.* permission and scope).
 * Exactly one primary branch per restaurant (enforced by a unique generated column); the
 * primary branch cannot be deactivated or deleted; assigned branches cannot be deleted.
 */
class BranchService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
    ) {}

    /** @param  array{name: string, slug: string, address?: ?string, phone?: ?string, latitude?: mixed, longitude?: mixed}  $data */
    public function create(array $data, User $actor): Branch
    {
        $tenant = $this->context->tenantOrFail('create branch');

        return DB::transaction(function () use ($data, $actor, $tenant): Branch {
            $this->features->reserve($tenant, 'branches.limit');
            $branch = new Branch($this->attributes($data));
            $branch->forceFill(['status' => BranchStatus::Active, 'is_primary' => false])->save();
            $this->audit->record('branch.created', $branch, ['name' => $branch->name, 'slug' => $branch->slug], actor: $actor);

            return $branch;
        });
    }

    /** @param  array{name: string, slug: string, address?: ?string, phone?: ?string, latitude?: mixed, longitude?: mixed}  $data */
    public function update(Branch $branch, array $data, User $actor): Branch
    {
        return DB::transaction(function () use ($branch, $data, $actor): Branch {
            $locked = $this->lock($branch);
            $locked->fill($this->attributes($data));
            $changes = array_keys($locked->getDirty());
            $locked->save();
            $this->audit->record('branch.updated', $locked, ['changed' => $changes], actor: $actor);

            return $locked;
        });
    }

    public function setStatus(Branch $branch, BranchStatus $status, User $actor): void
    {
        DB::transaction(function () use ($branch, $status, $actor): void {
            $locked = $this->lock($branch);

            if ($locked->is_primary && $status !== BranchStatus::Active) {
                throw new BranchProtected(__('The primary branch cannot be deactivated. Make another branch primary first.'));
            }

            if ($locked->status === $status) {
                return;
            }

            if ($status === BranchStatus::Active) {
                // Reactivating counts against the plan's branch limit (ADR-0014).
                $this->features->reserve($this->context->tenantOrFail('activate branch'), 'branches.limit');
            }

            $locked->forceFill(['status' => $status])->save();
            $this->audit->record('branch.status_changed', $locked, ['to' => $status->value], actor: $actor);
        });
    }

    /** Moves the primary flag under a tenant-row lock so concurrent changes serialise. */
    public function makePrimary(Branch $branch, User $actor): void
    {
        $tenant = $this->context->tenantOrFail('change primary branch');

        DB::transaction(function () use ($branch, $actor, $tenant): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $locked = $this->lock($branch);

            if ($locked->is_primary) {
                return;
            }

            if (! $locked->isActive()) {
                throw new BranchProtected(__('Only an active branch can be the primary branch.'));
            }

            $previous = Branch::query()->where('is_primary', true)->lockForUpdate()->first();
            $previous?->forceFill(['is_primary' => false])->save();
            $locked->forceFill(['is_primary' => true])->save();

            $this->audit->record('branch.primary_changed', $locked, ['previous' => $previous?->public_id], actor: $actor);
        });
    }

    public function delete(Branch $branch, User $actor): void
    {
        DB::transaction(function () use ($branch, $actor): void {
            $locked = $this->lock($branch);

            if ($locked->is_primary) {
                throw new BranchProtected(__('The primary branch cannot be deleted.'));
            }

            if (DB::table('membership_branches')->where('branch_id', $locked->id)->lockForUpdate()->exists()) {
                throw new BranchProtected(__('Employees are assigned to this branch. Deactivate it instead, or change their branches first.'));
            }

            if (DB::table('restaurant_tables')->where('branch_id', $locked->id)->lockForUpdate()->exists()) {
                throw new BranchProtected(__('This branch has tables. Deactivate it instead, or delete its tables first.'));
            }

            if (DB::table('qr_codes')->where('branch_id', $locked->id)->lockForUpdate()->exists()) {
                throw new BranchProtected(__('This branch has QR codes. Deactivate the branch instead: printed codes must keep working or show a clear message.'));
            }
            // Offers and vouchers refer to their branches (Phase 08, ADR-0018).
            if (DB::table('campaign_branches')->where('branch_id', $locked->id)->exists()
                || DB::table('coupons')->where('branch_id', $locked->id)->exists()
                || DB::table('coupon_redemptions')->where('branch_id', $locked->id)->exists()) {
                throw new BranchProtected(__('This branch is used by offers or vouchers. Deactivate the branch instead.'));
            }

            $this->audit->record('branch.deleted', $locked, ['name' => $locked->name, 'slug' => $locked->slug], actor: $actor);
            $locked->delete();
        });
    }

    private function lock(Branch $branch): Branch
    {
        return Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
    }

    /** @param  array<string, mixed>  $data  @return array<string, mixed> */
    private function attributes(array $data): array
    {
        $attributes = [
            'name' => trim((string) $data['name']),
            'slug' => (string) $data['slug'],
            'address' => ($a = trim((string) ($data['address'] ?? ''))) === '' ? null : $a,
            'phone' => ($p = trim((string) ($data['phone'] ?? ''))) === '' ? null : $p,
        ];

        // Location is optional but always given as a pair (validated by the request).
        if (array_key_exists('latitude', $data) || array_key_exists('longitude', $data)) {
            $lat = $data['latitude'] ?? null;
            $lng = $data['longitude'] ?? null;
            $set = $lat !== null && $lat !== '' && $lng !== null && $lng !== '';
            $attributes['latitude'] = $set ? number_format((float) $lat, 7, '.', '') : null;
            $attributes['longitude'] = $set ? number_format((float) $lng, 7, '.', '') : null;
        }

        return $attributes;
    }
}
