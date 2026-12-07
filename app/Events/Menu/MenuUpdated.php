<?php

namespace App\Events\Menu;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A menu's settings, structure, schedule or status changed (other than publishing). Dispatched after commit. */
final class MenuUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $menuId,
        public readonly string $change,
    ) {}
}
