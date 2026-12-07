<?php

namespace App\Services\Access;

use App\DTOs\Access\EmployeeAccessData;
use App\DTOs\Access\EmployeeData;
use App\DTOs\Access\EmployeeDetailsData;
use App\DTOs\Access\InvitationResult;
use App\Enums\Access\BranchScope;
use App\Enums\Tenancy\EmploymentStatus;
use App\Enums\Tenancy\MembershipStatus;
use App\Events\Access\EmployeeAccessChanged;
use App\Events\Access\EmployeeInvited;
use App\Exceptions\Access\AlreadyMember;
use App\Exceptions\Access\InvitationRecipientMismatch;
use App\Exceptions\Access\InvitationResendLimited;
use App\Exceptions\Access\InvitationUnavailable;
use App\Exceptions\Access\OwnershipProtected;
use App\Exceptions\Access\PrivilegeEscalation;
use App\Models\Access\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\EmployeeInvitation;
use App\Models\Tenancy\EmployeeProfile;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Notifications\Tenancy\AddedToRestaurantNotification;
use App\Notifications\Tenancy\EmployeeInvitationNotification;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Support\Access\PermissionCatalog;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SRS §10 EmployeeService: invitations and the employee lifecycle (ADR-0013).
 *
 * Every method runs in one transaction, locks the rows it decides on, enforces
 * AccessAuthority (no privilege escalation, no access beyond the actor's branches),
 * writes an audit record and dispatches its events/emails only after commit.
 * Restaurant-side methods expect the tenant context to be set (the workspace request);
 * invitation acceptance establishes it itself from the invitation.
 */
class EmployeeService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AccessAuthority $authority,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
    ) {}

    // ---------------------------------------------------------------- invitations

    public function invite(EmployeeData $data, User $actor): InvitationResult
    {
        $tenant = $this->context->tenantOrFail('invite employee');

        return DB::transaction(function () use ($data, $actor, $tenant): InvitationResult {
            $actorMembership = $this->actorMembership($actor, $tenant);
            $this->assertAccessWithinAuthority($actorMembership, $data->access);

            $existing = User::query()->where('email', $data->email)->first();
            if ($existing !== null && $this->access->activeMembership($existing, $tenant) !== null) {
                throw new AlreadyMember;
            }

            // An open invitation holds an employee place until accepted or revoked (ADR-0014).
            // Quota lock (tenant row) first: the billing lock order.
            $this->features->reserve($tenant, 'employees.limit');

            if (EmployeeInvitation::query()->where('pending_email', $data->email)->lockForUpdate()->exists()) {
                throw new AlreadyMember(__('An invitation is already open for this email. Re-send or revoke it instead.'));
            }

            $token = $this->newToken();
            $invitation = new EmployeeInvitation;
            $invitation->forceFill([
                'email' => $data->email,
                'name' => $data->name,
                'phone' => $data->phone,
                'job_title' => $data->jobTitle,
                'token_hash' => EmployeeInvitation::hashToken($token),
                'branch_scope' => $data->access->branchScope,
                'role_ids' => $data->access->roleIds,
                'branch_ids' => $data->access->branchIds,
                'invited_by' => $actor->id,
                'expires_at' => $this->expiry(),
                'last_sent_at' => now(),
                'send_count' => 1,
            ])->save();

            $this->audit->record('employee.invited', $invitation, [
                'email' => $data->email,
                'role_ids' => $data->access->roleIds,
                'branch_scope' => $data->access->branchScope->value,
                'branch_ids' => $data->access->branchIds,
            ], actor: $actor);

            $this->sendInvitationAfterCommit($invitation, $token, $tenant, $actor, resent: false);

            return new InvitationResult($invitation, $token);
        });
    }

    public function resend(EmployeeInvitation $invitation, User $actor): InvitationResult
    {
        $tenant = $this->context->tenantOrFail('resend invitation');

        return DB::transaction(function () use ($invitation, $actor, $tenant): InvitationResult {
            $locked = EmployeeInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $actorMembership = $this->actorMembership($actor, $tenant);

            if (! $locked->isOpen()) {
                throw new InvitationUnavailable;
            }

            $this->assertAccessWithinAuthority($actorMembership, $this->accessOf($locked));

            $cooldown = (int) config('tenancy.invitations.resend_cooldown_seconds', 60);
            if ($locked->send_count >= (int) config('tenancy.invitations.max_sends', 5)
                || ($locked->last_sent_at !== null && $locked->last_sent_at->gt(now()->subSeconds($cooldown)))) {
                throw new InvitationResendLimited;
            }

            $token = $this->newToken();
            $locked->forceFill([
                'token_hash' => EmployeeInvitation::hashToken($token), // the previous link stops working
                'expires_at' => $this->expiry(),
                'last_sent_at' => now(),
                'send_count' => $locked->send_count + 1,
            ])->save();

            $this->audit->record('employee.invitation_resent', $locked, ['send_count' => $locked->send_count], actor: $actor);
            $this->sendInvitationAfterCommit($locked, $token, $tenant, $actor, resent: true);

            return new InvitationResult($locked, $token);
        });
    }

    public function revoke(EmployeeInvitation $invitation, User $actor): void
    {
        $tenant = $this->context->tenantOrFail('revoke invitation');

        DB::transaction(function () use ($invitation, $actor, $tenant): void {
            $locked = EmployeeInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $actorMembership = $this->actorMembership($actor, $tenant);

            if (! $locked->isOpen()) {
                throw new InvitationUnavailable;
            }

            $this->assertAccessWithinAuthority($actorMembership, $this->accessOf($locked));

            $locked->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->id])->save();
            $this->audit->record('employee.invitation_revoked', $locked, ['email' => $locked->email], actor: $actor);
        });
    }

    /**
     * Read-only lookup for the invitation page. Returns null for anything not usable, so the
     * page does not reveal whether a token ever existed.
     *
     * @return array{invitation: EmployeeInvitation, tenant: Tenant}|null
     */
    public function findUsable(string $plainToken): ?array
    {
        $invitation = EmployeeInvitation::acrossTenants()
            ->where('token_hash', EmployeeInvitation::hashToken($plainToken))
            ->first();

        if ($invitation === null || ! $invitation->isUsable()) {
            return null;
        }

        $tenant = Tenant::query()->find($invitation->tenant_id);

        if ($tenant === null || ! ($tenant->status->allowsWorkspace() || $tenant->status->allowsSetup())) {
            return null;
        }

        return ['invitation' => $invitation, 'tenant' => $tenant];
    }

    /**
     * Accept an invitation as the signed-in user. Single use: the invitation row is locked,
     * so of two concurrent acceptances exactly one succeeds. The roles and branches are
     * re-validated against the inviter's CURRENT authority.
     */
    public function accept(#[\SensitiveParameter] string $plainToken, User $user): TenantMembership
    {
        return DB::transaction(function () use ($plainToken, $user): TenantMembership {
            $invitation = EmployeeInvitation::acrossTenants()
                ->where('token_hash', EmployeeInvitation::hashToken($plainToken))
                ->lockForUpdate()
                ->first();

            if ($invitation === null || ! $invitation->isUsable()) {
                throw new InvitationUnavailable;
            }

            $tenant = Tenant::query()->find($invitation->tenant_id);
            if ($tenant === null || ! ($tenant->status->allowsWorkspace() || $tenant->status->allowsSetup())) {
                throw new InvitationUnavailable;
            }

            if (! $invitation->isFor($user)) {
                throw new InvitationRecipientMismatch;
            }

            if (! $user->isActive()) {
                throw new InvitationUnavailable;
            }

            // The token reached this mailbox, which proves control of the address.
            if (! $user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $this->context->run($tenant, function (Tenant $tenant) use ($invitation, $user): TenantMembership {
                $inviter = $invitation->invited_by !== null ? User::query()->find($invitation->invited_by) : null;
                $inviterMembership = $inviter !== null && $inviter->isActive() ? $this->access->activeMembership($inviter, $tenant) : null;

                if ($inviterMembership === null) {
                    throw new InvitationUnavailable(__('The person who invited you no longer has access to this restaurant. Ask for a new invitation.'));
                }

                $access = $this->accessOf($invitation, onlyActiveBranches: true);

                try {
                    $this->assertAccessWithinAuthority($inviterMembership, $access);
                } catch (PrivilegeEscalation) {
                    throw new InvitationUnavailable(__('This invitation is no longer valid. Ask for a new invitation.'));
                }

                $membership = $this->joinOrRejoin($user, $tenant);
                $this->applyAccess($membership, $access);
                $this->saveProfile($membership, new EmployeeDetailsData(null, $invitation->job_title, $invitation->phone));

                $invitation->forceFill([
                    'accepted_at' => now(),
                    'accepted_by' => $user->id,
                    'membership_id' => $membership->id,
                ])->save();

                $this->audit->record('employee.invitation_accepted', $membership, [
                    'invitation' => $invitation->public_id,
                    'role_ids' => $access->roleIds,
                    'branch_scope' => $access->branchScope->value,
                    'branch_ids' => $access->branchIds,
                ], actor: $user);
                EmployeeAccessChanged::dispatch($tenant->id, $membership->id, 'joined');

                return $membership;
            });
        });
    }

    /**
     * New person: create a verified account for the invited email (the token proves the
     * address) and accept, in one transaction.
     */
    public function registerAndAccept(#[\SensitiveParameter] string $plainToken, string $name, #[\SensitiveParameter] string $password, ?string $locale = null): User
    {
        return DB::transaction(function () use ($plainToken, $name, $password, $locale): User {
            $found = $this->findUsable($plainToken) ?? throw new InvitationUnavailable;

            if (User::query()->where('email', strtolower($found['invitation']->email))->exists()) {
                throw new InvitationRecipientMismatch(__('An account with this email already exists. Sign in to accept the invitation.'));
            }

            $user = new User([
                'name' => $name,
                'email' => strtolower($found['invitation']->email),
                'password' => $password,
                'locale' => $locale,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->accept($plainToken, $user);

            return $user;
        });
    }

    // ---------------------------------------------------------------- direct add

    /**
     * Add an employee without an acceptance step (owner-approved decision 6): an existing
     * account joins directly and is notified; a new email gets an account and a
     * "set your password" link.
     *
     * @return array{membership: TenantMembership, created: bool}
     */
    public function add(EmployeeData $data, User $actor): array
    {
        $tenant = $this->context->tenantOrFail('add employee');

        return DB::transaction(function () use ($data, $actor, $tenant): array {
            $actorMembership = $this->actorMembership($actor, $tenant);
            $this->assertAccessWithinAuthority($actorMembership, $data->access);

            $this->features->reserve($tenant, 'employees.limit');

            $user = User::query()->where('email', $data->email)->lockForUpdate()->first();
            $created = false;

            if ($user === null) {
                if ($data->name === null) {
                    throw new RuntimeException('A name is required to create an account.');
                }
                $user = new User([
                    'name' => $data->name,
                    'email' => $data->email,
                    'password' => Str::password(40),
                    'locale' => $tenant->locale,
                ]);
                $user->save();
                $created = true;
            } elseif ($this->access->activeMembership($user, $tenant) !== null) {
                throw new AlreadyMember;
            }

            $membership = $this->joinOrRejoin($user, $tenant);
            $this->applyAccess($membership, $data->access);
            $this->saveProfile($membership, new EmployeeDetailsData($data->employeeNumber, $data->jobTitle, $data->phone));

            $this->audit->record('employee.added', $membership, [
                'user_id' => $user->id,
                'account_created' => $created,
                'role_ids' => $data->access->roleIds,
                'branch_scope' => $data->access->branchScope->value,
                'branch_ids' => $data->access->branchIds,
            ], actor: $actor);
            EmployeeAccessChanged::dispatch($tenant->id, $membership->id, 'joined');

            DB::afterCommit(function () use ($user, $created, $tenant): void {
                if ($created) {
                    Password::broker()->sendResetLink(['email' => $user->email]);
                } else {
                    $user->notify(new AddedToRestaurantNotification($tenant->name, $tenant->slug, $tenant->locale));
                }
            });

            return ['membership' => $membership, 'created' => $created];
        });
    }

    // ---------------------------------------------------------------- lifecycle

    public function updateAccess(TenantMembership $target, EmployeeAccessData $access, User $actor): void
    {
        $tenant = $this->context->tenantOrFail('update employee access');

        DB::transaction(function () use ($target, $access, $actor, $tenant): void {
            $locked = $this->lockMembership($target);
            $actorMembership = $this->actorMembership($actor, $tenant);

            $this->guardTarget($actorMembership, $locked);
            $this->assertAccessWithinAuthority($actorMembership, $access);

            $before = $this->describeAccess($locked);
            $this->applyAccess($locked, $access);

            $this->audit->record('employee.access_updated', $locked, [
                'before' => $before,
                'after' => $this->describeAccess($locked),
            ], actor: $actor);
            EmployeeAccessChanged::dispatch($tenant->id, $locked->id, 'access_updated');
        });
    }

    public function updateDetails(TenantMembership $target, EmployeeDetailsData $details, User $actor): void
    {
        $tenant = $this->context->tenantOrFail('update employee details');

        DB::transaction(function () use ($target, $details, $actor, $tenant): void {
            $locked = $this->lockMembership($target);
            $actorMembership = $this->actorMembership($actor, $tenant);

            if ($locked->id !== $actorMembership->id) {
                $this->guardTarget($actorMembership, $locked);
            }

            $this->saveProfile($locked, $details);
            $this->audit->record('employee.details_updated', $locked, [
                'employee_number' => $details->employeeNumber,
                'job_title' => $details->jobTitle,
            ], actor: $actor);
        });
    }

    /** Revokes the membership's access immediately (next request / Livewire action). */
    public function deactivate(TenantMembership $target, User $actor, ?string $reason = null): void
    {
        $tenant = $this->context->tenantOrFail('deactivate employee');

        DB::transaction(function () use ($target, $actor, $reason, $tenant): void {
            $locked = $this->lockMembership($target);
            $actorMembership = $this->actorMembership($actor, $tenant);

            $this->guardTarget($actorMembership, $locked);

            if (! $locked->isActive()) {
                return;
            }

            $locked->forceFill([
                'status' => MembershipStatus::Inactive,
                'deactivated_at' => now(),
                'deactivated_by' => $actor->id,
            ])->save();
            EmployeeProfile::query()->where('membership_id', $locked->id)->update(['employment_status' => EmploymentStatus::Inactive->value]);

            $this->audit->record('employee.deactivated', $locked, ['reason' => $reason], actor: $actor);
            EmployeeAccessChanged::dispatch($tenant->id, $locked->id, 'deactivated');
        });
    }

    public function reactivate(TenantMembership $target, User $actor): void
    {
        $tenant = $this->context->tenantOrFail('reactivate employee');

        DB::transaction(function () use ($target, $actor, $tenant): void {
            $locked = $this->lockMembership($target);
            $actorMembership = $this->actorMembership($actor, $tenant);

            $this->guardTarget($actorMembership, $locked);

            if ($locked->isActive()) {
                return;
            }

            if (! $locked->is_owner) {
                $this->features->reserve($tenant, 'employees.limit');
            }

            $locked->forceFill(['status' => MembershipStatus::Active, 'deactivated_at' => null, 'deactivated_by' => null])->save();
            EmployeeProfile::query()->where('membership_id', $locked->id)->update(['employment_status' => EmploymentStatus::Active->value]);

            $this->audit->record('employee.reactivated', $locked, [], actor: $actor);
            EmployeeAccessChanged::dispatch($tenant->id, $locked->id, 'reactivated');
        });
    }

    /**
     * Owner-only ownership transfer (ADR-0013). The tenant row is locked first, so two
     * concurrent transfers (or a transfer racing anything else that locks the tenant)
     * serialise; the second re-reads ownership and fails. Exactly one owner remains.
     * The caller must have confirmed the owner's password and the restaurant slug.
     */
    public function transferOwnership(TenantMembership $newOwner, User $actor, #[\SensitiveParameter] string $password): void
    {
        $tenant = $this->context->tenantOrFail('transfer ownership');

        if (! Hash::check($password, (string) $actor->getAuthPassword())) {
            throw new OwnershipProtected(__('The password is incorrect.'));
        }

        DB::transaction(function () use ($newOwner, $actor, $tenant): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            $current = TenantMembership::query()
                ->where('user_id', $actor->id)
                ->where('is_owner', true)
                ->where('status', MembershipStatus::Active->value)
                ->lockForUpdate()
                ->first();

            if ($current === null) {
                throw PrivilegeEscalation::because('owner-only');
            }

            $target = $this->lockMembership($newOwner);
            $targetUser = $target->user;

            if ($target->id === $current->id || ! $target->isActive() || ! $targetUser->isActive() || ! $targetUser->hasVerifiedEmail()) {
                throw new OwnershipProtected(__('Ownership can only be transferred to another active member with a verified email address.'));
            }

            $ownerRole = $this->systemRole(PermissionCatalog::TENANT_OWNER);
            $managerRole = $this->systemRole('manager');

            $current->forceFill(['is_owner' => false, 'branch_scope' => BranchScope::All])->save();
            $current->roles()->sync([$managerRole->id => ['tenant_id' => $tenant->id]]);

            $target->forceFill(['is_owner' => true, 'branch_scope' => BranchScope::All])->save();
            $target->roles()->sync([$ownerRole->id => ['tenant_id' => $tenant->id]]);
            $target->branches()->detach();

            $this->assertSingleOwner($tenant);

            $this->audit->record('tenant.ownership_transferred', $tenant, [
                'from_membership' => $current->public_id,
                'to_membership' => $target->public_id,
                'to_user_id' => $targetUser->id,
            ], actor: $actor);
            EmployeeAccessChanged::dispatch($tenant->id, $current->id, 'ownership_released');
            EmployeeAccessChanged::dispatch($tenant->id, $target->id, 'ownership_received');
        });
    }

    // ---------------------------------------------------------------- helpers

    public function canManage(User $actor, TenantMembership $target): bool
    {
        $tenant = $this->context->tenant();
        $actorMembership = $tenant !== null ? $this->access->membershipFor($actor, $tenant) : null;

        return $actorMembership !== null && $this->authority->canManage($actorMembership, $target);
    }

    private function actorMembership(User $actor, Tenant $tenant): TenantMembership
    {
        $membership = $this->access->activeMembership($actor, $tenant);

        if ($membership === null || ! $actor->isActive()) {
            throw PrivilegeEscalation::because('actor-not-member');
        }

        return $membership;
    }

    private function guardTarget(TenantMembership $actor, TenantMembership $target): void
    {
        if ($target->is_owner || $target->id === $actor->id) {
            throw new OwnershipProtected($target->is_owner
                ? __('The restaurant owner cannot be changed this way.')
                : __('You cannot change your own access.'));
        }

        $this->authority->assertCanManage($actor, $target);
    }

    private function assertAccessWithinAuthority(TenantMembership $actor, EmployeeAccessData $access): void
    {
        $roles = $this->rolesFor($actor->tenant_id, $access->roleIds);
        $branches = $this->branchesFor($access->branchIds);

        if ($roles->count() !== count($access->roleIds) || $branches->count() !== count($access->branchIds)) {
            throw PrivilegeEscalation::because('unknown-role-or-branch');
        }

        $this->authority->assertCanAssignRoles($actor, $roles);
        $this->authority->assertCanAssignBranches($actor, $access->branchScope, $branches);
    }

    /** @return Collection<int, Role> */
    private function rolesFor(int $tenantId, array $ids): Collection
    {
        return $ids === [] ? new Collection : Role::query()->forTenant($tenantId)->whereIn('id', $ids)->get();
    }

    /** @return Collection<int, Branch> */
    private function branchesFor(array $ids, bool $onlyActive = false): Collection
    {
        return $ids === [] ? new Collection : Branch::query()->whereIn('id', $ids)
            ->when($onlyActive, fn ($q) => $q->where('status', 'active'))
            ->get();
    }

    private function accessOf(EmployeeInvitation $invitation, bool $onlyActiveBranches = false): EmployeeAccessData
    {
        $roleIds = $this->rolesFor($invitation->tenant_id, $invitation->role_ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $branchIds = $invitation->branch_scope === BranchScope::All
            ? []
            : $this->branchesFor($invitation->branch_ids, $onlyActiveBranches)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return new EmployeeAccessData(array_values($roleIds), $invitation->branch_scope, array_values($branchIds));
    }

    private function joinOrRejoin(User $user, Tenant $tenant): TenantMembership
    {
        $membership = TenantMembership::query()->where('user_id', $user->id)->lockForUpdate()->first();

        if ($membership !== null && $membership->isActive()) {
            throw new AlreadyMember;
        }

        $membership ??= new TenantMembership;
        $membership->forceFill([
            'user_id' => $user->id,
            'is_owner' => false,
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
            'deactivated_at' => null,
            'deactivated_by' => null,
        ])->save();

        return $membership;
    }

    private function applyAccess(TenantMembership $membership, EmployeeAccessData $access): void
    {
        $membership->forceFill(['branch_scope' => $access->branchScope])->save();

        $membership->roles()->sync(collect($access->roleIds)->mapWithKeys(fn (int $id) => [$id => ['tenant_id' => $membership->tenant_id]])->all());
        $membership->branches()->sync($access->branchScope === BranchScope::All
            ? []
            : collect($access->branchIds)->mapWithKeys(fn (int $id) => [$id => ['tenant_id' => $membership->tenant_id]])->all());
    }

    private function saveProfile(TenantMembership $membership, EmployeeDetailsData $details): void
    {
        $profile = EmployeeProfile::query()->where('membership_id', $membership->id)->first() ?? new EmployeeProfile;
        $profile->forceFill([
            'membership_id' => $membership->id,
            'employee_number' => $details->employeeNumber ?? $profile->employee_number,
            'job_title' => $details->jobTitle,
            'phone' => $details->phone,
            'employment_status' => $membership->isActive() ? EmploymentStatus::Active : EmploymentStatus::Inactive,
        ])->save();
    }

    /** @return array{roles: list<string>, branch_scope: string, branches: list<int>} */
    private function describeAccess(TenantMembership $membership): array
    {
        return [
            'roles' => $membership->roles()->pluck('code')->all(),
            'branch_scope' => $membership->branch_scope->value,
            'branches' => $membership->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    private function lockMembership(TenantMembership $membership): TenantMembership
    {
        return TenantMembership::query()->whereKey($membership->id)->lockForUpdate()->firstOrFail();
    }

    private function systemRole(string $code): Role
    {
        return Role::query()->whereNull('tenant_id')->where('scope', 'tenant')->where('code', $code)->where('is_system', true)->first()
            ?? throw new RuntimeException('The access catalogue is not seeded (run: php artisan db:seed --class=ProductionSeeder --force).');
    }

    private function assertSingleOwner(Tenant $tenant): void
    {
        $owners = TenantMembership::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('is_owner', true)
            ->count();

        if ($owners !== 1) {
            throw new OwnershipProtected;
        }
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function expiry(): Carbon
    {
        return now()->addDays(max(1, (int) config('tenancy.invitations.ttl_days', 7)));
    }

    private function sendInvitationAfterCommit(EmployeeInvitation $invitation, #[\SensitiveParameter] string $token, Tenant $tenant, User $actor, bool $resent): void
    {
        EmployeeInvited::dispatch($tenant->id, $invitation->id, $actor->id, $resent);

        $notification = new EmployeeInvitationNotification($tenant->name, $actor->name, $token, $invitation->expires_at, $tenant->locale);
        $email = $invitation->email;

        DB::afterCommit(fn () => Notification::route('mail', $email)->notify($notification));
    }
}
