<?php

namespace App\Policies;

use App\Models\Menu\MenuItem;
use App\Models\User;

/** Menu items follow the menu rules (MenuPolicy, ADR-0016): editing needs all-branch scope. */
class MenuItemPolicy
{
    public function __construct(private readonly MenuPolicy $menus) {}

    public function viewAny(User $user): bool
    {
        return $this->menus->viewAny($user);
    }

    public function view(User $user, MenuItem $item): bool
    {
        return $this->menus->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->menus->create($user);
    }

    public function update(User $user, ?MenuItem $item = null): bool
    {
        return $this->menus->update($user);
    }

    public function delete(User $user, ?MenuItem $item = null): bool
    {
        return $this->menus->delete($user);
    }
}
