<?php

namespace App\Listeners\Menu;

use App\Events\Menu\MenuItemUpdated;
use App\Events\Menu\MenuPublished;
use App\Events\Menu\MenuUpdated;
use App\Services\Menu\MenuCache;

/** Drops the restaurant's cached menus after any menu change has committed (SRS §10). */
final class InvalidateMenuCache
{
    public function __construct(private readonly MenuCache $cache) {}

    public function handle(MenuPublished|MenuUpdated|MenuItemUpdated $event): void
    {
        $this->cache->invalidate($event->tenantId);
    }
}
