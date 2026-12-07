<?php

namespace App\Services\Platform;

use App\Enums\UserStatus;
use App\Exceptions\Access\OwnershipProtected;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Platform user administration (SRS §03 "platform operations: users", ADR-0013).
 * Suspending an account blocks it everywhere (all restaurants and the platform) from the
 * next request. Nobody can suspend themselves or a platform Owner here. Callers authorize
 * with platform.users.manage.
 */
class PlatformUserService
{
    public function __construct(private readonly AuditService $audit) {}

    public function setStatus(User $target, UserStatus $status, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($target, $status, $actor, $reason): void {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ($locked->id === $actor->id) {
                throw new OwnershipProtected(__('You cannot change the status of your own account.'));
            }

            if ($this->isPlatformOwner($locked)) {
                throw new OwnershipProtected(__('A platform owner\'s account cannot be suspended here.'));
            }

            if ($locked->status === $status) {
                return;
            }

            $from = $locked->status;
            $locked->forceFill(['status' => $status])->save();

            $this->audit->record('platform.user.status_changed', $locked, [
                'from' => $from->value,
                'to' => $status->value,
                'reason' => $reason,
            ], tenantId: null, actor: $actor);
        });
    }

    public function isPlatformOwner(User $user): bool
    {
        return $user->platformRoles()->where('code', PermissionCatalog::PLATFORM_OWNER)->exists();
    }
}
