<?php

namespace App\Http\Controllers\Platform;

use App\Enums\UserStatus;
use App\Exceptions\Access\OwnershipProtected;
use App\Exceptions\Domain\LastPlatformOwner;
use App\Http\Controllers\Controller;
use App\Models\Access\Role;
use App\Models\Audit\ActivityLog;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Services\Access\TwoFactorService;
use App\Services\Platform\PlatformUserService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform users (SRS §03 "platform operations: users, roles"). Restaurant memberships are
 * shown read-only: platform staff never manage restaurant access (no privilege inheritance).
 */
class UserController extends Controller
{
    public function __construct(
        private readonly PlatformUserService $users,
        private readonly PlatformAccessService $platform,
        private readonly TwoFactorService $twoFactor,
    ) {}

    /** Support reset of two-step sign-in (ADR-0022 §1): audited, with a reason. */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->twoFactor->canReset($request->user(), $user), 403);
        $validated = $request->validate(['two_factor_reason' => ['required', 'string', 'max:255']]);
        $this->twoFactor->reset($user, $request->user(), $validated['two_factor_reason']);

        return back()->with('status', __('Two-step sign-in was reset. The user sets it up again at their next sign-in.'));
    }

    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        return view('platform.users.index');
    }

    public function show(User $user): View
    {
        Gate::authorize('view', $user);

        return view('platform.users.show', [
            'user' => $user,
            'memberships' => $user->memberships()->with('tenant:id,name,slug,status,public_id')->get(),
            'platformRoles' => $user->platformRoles()->get(),
            'allPlatformRoles' => Role::query()->platform()->orderBy('id')->get(),
            'canChangeStatus' => Gate::allows('changeStatus', $user),
            'canManageRoles' => Gate::allows('manageRoles', $user),
            'twoFactorEnabled' => $this->twoFactor->enabled($user),
            'canResetTwoFactor' => $this->twoFactor->canReset(request()->user(), $user),
            'activity' => ActivityLog::query()
                ->where('subject_type', 'users')->where('subject_id', $user->id)
                ->latest('occurred_at')->latest('id')->limit(15)->get(),
        ]);
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('changeStatus', $user);
        $validated = $request->validate([
            'status' => ['required', Rule::in([UserStatus::Active->value, UserStatus::Suspended->value])],
            'reason' => [Rule::requiredIf($request->input('status') === UserStatus::Suspended->value), 'nullable', 'string', 'max:255'],
        ]);

        try {
            $this->users->setStatus($user, UserStatus::from($validated['status']), $request->user(), $validated['reason'] ?? null);
        } catch (OwnershipProtected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $validated['status'] === 'suspended'
            ? __('Account suspended. The user is signed out everywhere on their next request.')
            : __('Account reactivated.'));
    }

    public function grantRole(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manageRoles', $user);
        $validated = $request->validate(['role' => ['required', Rule::in(array_keys(PermissionCatalog::platformRoles()))]]);

        $this->platform->grantRole($user, $validated['role'], $request->user());

        return back()->with('status', $user->hasVerifiedEmail() && $user->isActive()
            ? __('Platform role granted.')
            : __('Platform role granted. It applies once the account is active and its email is verified.'));
    }

    public function revokeRole(Request $request, User $user, string $roleCode): RedirectResponse
    {
        Gate::authorize('manageRoles', $user);
        abort_unless(array_key_exists($roleCode, PermissionCatalog::platformRoles()), 404);

        try {
            $this->platform->revokeRole($user, $roleCode, $request->user());
        } catch (LastPlatformOwner) {
            return back()->with('error', __('The last platform owner cannot be removed. Grant the owner role to someone else first.'));
        }

        return back()->with('status', __('Platform role revoked.'));
    }
}
