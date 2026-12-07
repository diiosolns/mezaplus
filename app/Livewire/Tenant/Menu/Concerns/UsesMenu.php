<?php

namespace App\Livewire\Tenant\Menu\Concerns;

use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Menu\Menu;
use Livewire\Attributes\Locked;

/**
 * A Livewire component working on one menu: the menu id is locked on mount and the menu is
 * re-read (inside the tenant scope, so another restaurant's menu is not found) on every action.
 */
trait UsesMenu
{
    #[Locked]
    public string $menuPublicId = '';

    protected function menu(): Menu
    {
        return Menu::query()->where('public_id', $this->menuPublicId)->firstOrFail();
    }

    /** Runs a service call and shows a rule violation next to its field. */
    protected function attempt(callable $action, string $field = 'name'): bool
    {
        try {
            $action();

            return true;
        } catch (MenuRuleViolation $e) {
            $this->addError($e->field ?? $field, $e->getMessage());

            return false;
        }
    }
}
