<?php

namespace App\Services\Tenancy;

use App\Enums\Tenancy\TenantStatus;
use App\Events\Tenancy\TenantStatusChanged;
use App\Exceptions\Tenancy\InvalidTenantTransition;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * Tenant lifecycle (SRS §03: approve, activate, suspend, archive; ADR-0012).
 *
 * The tenant row is locked (SELECT … FOR UPDATE) and the transition validated against the
 * locked, current status — never against a possibly stale model — so concurrent platform
 * actions are serialised and an archived tenant cannot be reactivated by a late request.
 */
class TenantStatusService
{
    public function __construct(private readonly AuditService $audit) {}

    public function transition(Tenant $tenant, TenantStatus $to, User $actor, ?string $reason = null): Tenant
    {
        $updated = DB::transaction(function () use ($tenant, $to, $actor, $reason): Tenant {
            /** @var Tenant $locked */
            $locked = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($to)) {
                throw new InvalidTenantTransition($from, $to);
            }

            $now = now();
            $changes = ['status' => $to];

            match ($to) {
                TenantStatus::Active => $changes += [
                    'approved_at' => $locked->approved_at ?? $now,
                    'activated_at' => $now,
                    'suspended_at' => null,
                ],
                TenantStatus::Suspended => $changes += ['suspended_at' => $now],
                TenantStatus::Archived => $changes += ['archived_at' => $now],
                TenantStatus::Pending => null,
            };

            $locked->forceFill($changes)->save();

            $this->audit->record('tenant.status_changed', $locked, array_filter([
                'from' => $from->value,
                'to' => $to->value,
                'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
            ], fn ($v) => $v !== null), tenantId: $locked->id, actor: $actor);

            TenantStatusChanged::dispatch($locked->id, $from->value, $to->value, $actor->id);

            return $locked;
        });

        $tenant->setRawAttributes($updated->getAttributes(), true);

        return $tenant;
    }
}
