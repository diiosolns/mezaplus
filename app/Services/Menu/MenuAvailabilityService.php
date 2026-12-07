<?php

namespace App\Services\Menu;

use App\Enums\Tenancy\MenuStatus;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuBranch;
use App\Models\Menu\MenuSchedule;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\SubscriptionService;
use App\Support\Locales;
use App\Support\TenantContext;
use App\Support\Time\WeeklySchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * SRS §10 MenuAvailabilityService::resolve(tenant, branch, date) (ADR-0016): the menus a
 * customer can see at a branch at a moment — published, assigned to the branch (no branches
 * = every branch) and inside their schedule in the restaurant's timezone (overnight windows
 * included), for an active restaurant whose public menu is visible under its subscription.
 * Drafts and archived menus never appear.
 *
 * Results are cached per tenant and branch until the next schedule boundary (at most
 * config menu.cache_ttl_seconds) and dropped by any menu change (MenuCache version).
 */
class MenuAvailabilityService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly MenuCache $cache,
        private readonly SubscriptionService $subscriptions,
        private readonly MenuViewBuilder $views,
    ) {}

    /** @return Collection<int, Menu> */
    public function resolve(Tenant $tenant, ?Branch $branch, CarbonInterface $at): Collection
    {
        return $this->context->run($tenant, function () use ($tenant, $branch, $at): Collection {
            if (! $this->publicVisible($tenant)) {
                return new Collection;
            }

            $ids = $this->activeIds($tenant, $branch, CarbonImmutable::instance($at));

            return Menu::query()->whereIn('id', $ids ?: [0])->orderBy('sort_order')->orderBy('id')->get();
        });
    }

    /**
     * The customer view of one menu, or null when it is not available there and then (draft,
     * archived, another branch, outside its schedule, restaurant not public).
     *
     * @return array<string, mixed>|null
     */
    public function publicMenu(Tenant $tenant, string $menuPublicId, ?Branch $branch, ?string $locale, CarbonInterface $at): ?array
    {
        $locale = Locales::isSupported($locale) ? $locale : $tenant->locale;
        $menu = $this->resolve($tenant, $branch, $at)->firstWhere('public_id', $menuPublicId);
        if ($menu === null) {
            return null;
        }

        return $this->context->run($tenant, fn (): array => $this->cache->remember(
            $tenant->id,
            'view:'.$menu->id.':'.($branch?->id ?? 'all').':'.$locale,
            now()->addSeconds((int) config('menu.cache_ttl_seconds', 86400)),
            fn (): array => $this->views->build($menu, $branch, $locale),
        ));
    }

    /** Is the menu published and offered at that branch at that moment? */
    public function isAvailable(Menu $menu, ?Branch $branch, CarbonInterface $at): bool
    {
        $tenant = $this->context->tenantOrFail('check menu availability');

        return $menu->status === MenuStatus::Published
            && $this->offeredAt($menu->id, $branch)
            && $this->schedule($menu->id)->isActiveAt(CarbonImmutable::instance($at)->setTimezone($tenant->timezone));
    }

    /** Start or end of the next schedule window after $at (null = no schedule). */
    public function nextChange(Menu $menu, CarbonInterface $at): ?CarbonImmutable
    {
        $tenant = $this->context->tenantOrFail('check menu schedule');

        return $this->schedule($menu->id)->nextBoundary(CarbonImmutable::instance($at)->setTimezone($tenant->timezone))?->utc();
    }

    private function publicVisible(Tenant $tenant): bool
    {
        return $tenant->isActive() && $this->subscriptions->publicMenuVisible($tenant);
    }

    /** @return list<int> */
    private function activeIds(Tenant $tenant, ?Branch $branch, CarbonImmutable $at): array
    {
        $key = 'active:'.($branch?->id ?? 'all');
        $cached = $this->cache->get($tenant->id, $key);
        if (is_array($cached) && $at->getTimestamp() >= $cached['from'] && $at->getTimestamp() < $cached['until']) {
            return $cached['ids'];
        }

        $local = $at->setTimezone($tenant->timezone);
        $until = $at->addSeconds((int) config('menu.cache_ttl_seconds', 86400));
        $ids = [];
        foreach (Menu::query()->where('status', MenuStatus::Published->value)->orderBy('sort_order')->orderBy('id')->get(['id']) as $menu) {
            if (! $this->offeredAt($menu->id, $branch)) {
                continue;
            }
            $schedule = $this->schedule($menu->id);
            if ($schedule->isActiveAt($local)) {
                $ids[] = $menu->id;
            }
            if (($next = $schedule->nextBoundary($local)) !== null && $next->lessThan($until)) {
                $until = $next->utc();
            }
        }

        $this->cache->put($tenant->id, $key, ['ids' => $ids, 'from' => $at->getTimestamp(), 'until' => $until->getTimestamp()], $until);

        return $ids;
    }

    private function offeredAt(int $menuId, ?Branch $branch): bool
    {
        $assigned = MenuBranch::query()->where('menu_id', $menuId)->pluck('branch_id');

        return $assigned->isEmpty() || ($branch !== null && $assigned->contains($branch->id));
    }

    private function schedule(int $menuId): WeeklySchedule
    {
        return WeeklySchedule::of(MenuSchedule::query()->where('menu_id', $menuId)->get()
            ->map(fn (MenuSchedule $s): array => ['day' => $s->day_of_week, 'starts' => (string) $s->starts_at, 'ends' => (string) $s->ends_at])->all());
    }
}
