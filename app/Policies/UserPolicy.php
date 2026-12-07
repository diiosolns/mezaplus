<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Platform\PlatformUserService;
use Illuminate\Support\Facades\Gate;

/** Platform administration of user accounts (platform.users.*, platform.roles.manage). */
class UserPolicy
{
    public function __construct(private readonly PlatformUserService $users) {}

    public function viewAny(User $actor): bool
    {
        return Gate::forUser($actor)->allows('platform.users.view');
    }

    public function view(User $actor, User $user): bool
    {
        return Gate::forUser($actor)->allows('platform.users.view');
    }

    public function changeStatus(User $actor, User $user): bool
    {
        return Gate::forUser($actor)->allows('platform.users.manage')
            && $actor->id !== $user->id
            && ! $this->users->isPlatformOwner($user);
    }

    public function manageRoles(User $actor, User $user): bool
    {
        return Gate::forUser($actor)->allows('platform.roles.manage');
    }
}
