<?php

namespace App\Events\Menu;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A menu was published (SRS §10). Dispatched after commit; listeners clear the restaurant's menu cache. */
final class MenuPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $menuId,
        public readonly string $change,
    ) {}
}
