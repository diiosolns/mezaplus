<?php

namespace App\Events\Menu;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A menu item, its prices, availability, photos or links changed (SRS §10). Dispatched after commit. */
final class MenuItemUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $menuItemId,
        public readonly string $change,
    ) {}
}
