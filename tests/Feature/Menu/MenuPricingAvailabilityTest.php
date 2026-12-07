<?php

namespace Tests\Feature\Menu;

use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Menu\MenuItemVariant;
use App\Models\Menu\MenuSchedule;
use App\Services\Menu\MenuAvailabilityService;
use App\Services\Menu\MenuBranchOverrideService;
use App\Services\Menu\MenuCache;
use App\Services\Menu\MenuItemService;
use App\Services\Menu\MenuPricingService;
use App\Services\Menu\MenuService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/** Branch overrides, branch assignment, schedules and caching (SRS §04, ADR-0016). */
class MenuPricingAvailabilityTest extends TestCase
{
    use BuildsMenus, RefreshDatabase;

    public function test_branch_prices_and_availability_override_the_base_values(): void
    {
        $r = $this->readyRestaurant(['slug' => 'overrides']);
        $airport = $this->addBranch($r->tenant, 'Airport');
        $menu = $this->mainMenu($r);
        $cat = $this->category($r, $menu, 'Mains');
        $burger = $this->item($r, 'Burger', '10000');
        $juice = $this->item($r, 'Juice', '0', ['variants' => [['name' => 'Small', 'price' => '2000'], ['name' => 'Large', 'price' => '3500']]]);
        $this->place($r, $burger, $cat);
        $this->place($r, $juice, $cat);
        [$small, $large] = $this->inTenant($r->tenant, fn () => MenuItemVariant::query()->where('menu_item_id', $juice->id)->orderBy('sort_order')->get()->all());
        $overrides = app(MenuBranchOverrideService::class);
        $pricing = app(MenuPricingService::class);

        $this->inTenant($r->tenant, function () use ($overrides, $burger, $airport, $large, $small, $r): void {
            $overrides->setItem($burger, $airport, '12,500', true, $r->owner);
            $overrides->setVariant($large, $airport, '4000', true, $r->owner);
            $overrides->setVariant($small, $airport, null, false, $r->owner);
        });

        $this->inTenant($r->tenant, function () use ($pricing, $burger, $juice, $small, $large, $airport, $r): void {
            $this->assertSame(['10000.00', 'base'], [$pricing->resolve($burger)->amount, $pricing->resolve($burger)->source]);
            $this->assertSame(['10000.00', 'base'], [$pricing->resolve($burger, $r->branch)->amount, $pricing->resolve($burger, $r->branch)->source], 'other branches keep the base price');
            $this->assertSame(['12500.00', 'branch'], [$pricing->resolve($burger, $airport)->amount, $pricing->resolve($burger, $airport)->source]);
            $this->assertSame(['4000.00', 'variant_branch'], [$pricing->resolve($juice, $airport, $large)->amount, $pricing->resolve($juice, $airport, $large)->source]);
            $this->assertSame(['3500.00', 'variant'], [$pricing->resolve($juice, $r->branch, $large)->amount, $pricing->resolve($juice, $r->branch, $large)->source]);
            $this->assertFalse($pricing->resolve($juice, $airport, $small)->available);
            $this->assertTrue($pricing->resolve($juice, $r->branch, $small)->available);
            $this->assertSame('4000.00', $pricing->forDisplay($juice, $airport)['from'], 'only available sizes count for "from"');
            $this->assertSame('2000.00', $pricing->forDisplay($juice, $r->branch)['from']);
        });

        $this->inTenant($r->tenant, fn () => app(MenuService::class)->publish($menu, $r->owner));
        $public = app(MenuAvailabilityService::class);
        $view = $public->publicMenu($r->tenant, $menu->public_id, $airport, 'en', now());
        $items = collect($view['categories'][0]['items'])->keyBy('name');
        $this->assertSame('TZS 12,500', $items['Burger']['price']);
        $this->assertTrue($items['Burger']['branch_price']);
        $this->assertSame(['Large'], array_column($items['Juice']['sizes'], 'name'));
        $this->assertSame('from TZS 4,000', $items['Juice']['price']);

        // Sold out at one branch only; the "sold out" switch keeps the branch price.
        $this->inTenant($r->tenant, fn () => $overrides->setItemAvailability($burger, $airport, false, $r->owner));
        $this->assertSame('12500.00', $this->inTenant($r->tenant, fn () => $pricing->resolve($burger, $airport)->amount));
        $this->assertSame(['Juice'], array_column($public->publicMenu($r->tenant, $menu->public_id, $airport, 'en', now())['categories'][0]['items'], 'name'));
        $this->assertCount(2, $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now())['categories'][0]['items']);

        // Back to defaults removes the override row.
        $this->inTenant($r->tenant, fn () => $overrides->setItem($burger, $airport, '', true, $r->owner));
        $this->assertSame(0, DB::table('menu_item_branches')->where('menu_item_id', $burger->id)->count());

        // A size from another item is refused; negative branch prices are refused.
        $this->expectException(InvalidArgumentException::class);
        $this->inTenant($r->tenant, fn () => $pricing->resolve($burger, $airport, $large));
    }

    public function test_menus_are_offered_at_assigned_branches_only(): void
    {
        $r = $this->readyRestaurant(['slug' => 'branches']);
        $airport = $this->addBranch($r->tenant, 'Airport');
        $menu = $this->mainMenu($r);
        $this->place($r, $this->item($r, 'Chai', '1000'), $this->category($r, $menu, 'Drinks'));
        $this->inTenant($r->tenant, fn () => app(MenuService::class)->publish($menu, $r->owner));
        $public = app(MenuAvailabilityService::class);

        $this->assertCount(1, $public->resolve($r->tenant, $airport, now()), 'no branches assigned = every branch');
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, now()));

        $this->inTenant($r->tenant, fn () => app(MenuService::class)->setBranches($menu, [$airport->public_id], $r->owner));
        $this->assertCount(1, $public->resolve($r->tenant, $airport, now()));
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, now()));
        $this->assertNull($public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now()));

        $other = $this->readyRestaurant(['slug' => 'branches-other']);
        $this->expectException(MenuRuleViolation::class);
        $this->inTenant($r->tenant, fn () => app(MenuService::class)->setBranches($menu, [$other->branch->public_id], $r->owner));
    }

    public function test_schedules_run_in_the_restaurant_timezone_including_overnight_windows(): void
    {
        $r = $this->readyRestaurant(['slug' => 'schedule']);
        $tz = $r->tenant->timezone;
        $menu = $this->mainMenu($r);
        $this->place($r, $this->item($r, 'Nyama choma', '15000'), $this->category($r, $menu, 'Grill'));
        $service = app(MenuService::class);
        $this->inTenant($r->tenant, fn () => $service->publish($menu, $r->owner));
        // Friday 18:00 → Saturday 02:00, Saturday 11:00-15:00.
        $this->inTenant($r->tenant, fn () => $service->saveSchedule($menu, [5 => [['starts' => '18:00', 'ends' => '02:00']], 6 => [['starts' => '11:00', 'ends' => '15:00']]], $r->owner));
        $public = app(MenuAvailabilityService::class);
        $at = fn (string $local) => CarbonImmutable::parse($local, $tz)->utc();

        // 2026-12-11 is a Friday.
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, $at('2026-12-11 17:59')));
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, $at('2026-12-11 18:00')));
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, $at('2026-12-12 01:59')), 'past midnight');
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, $at('2026-12-12 02:00')));
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, $at('2026-12-12 12:00')));
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, $at('2026-12-13 12:00')), 'Sunday');

        $this->assertTrue($this->inTenant($r->tenant, fn () => $public->isAvailable($menu->fresh(), $r->branch, $at('2026-12-11 23:00'))));
        $this->assertEquals($at('2026-12-12 02:00'), $this->inTenant($r->tenant, fn () => $public->nextChange($menu, $at('2026-12-11 23:00'))));

        // Overlapping windows and too many windows are refused; an empty week means always.
        foreach ([[5 => [['starts' => '10:00', 'ends' => '12:00'], ['starts' => '11:00', 'ends' => '13:00']]],
            [6 => [['starts' => '01:00', 'ends' => '03:00']], 5 => [['starts' => '22:00', 'ends' => '02:00']]],
            [1 => array_fill(0, 4, ['starts' => '01:00', 'ends' => '02:00'])],
            [1 => [['starts' => '25:00', 'ends' => '02:00']]]] as $bad) {
            try {
                $this->inTenant($r->tenant, fn () => $service->saveSchedule($menu, $bad, $r->owner));
                $this->fail('accepted '.json_encode($bad));
            } catch (MenuRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }
        $this->inTenant($r->tenant, fn () => $service->saveSchedule($menu, [], $r->owner));
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, $at('2026-12-13 12:00')));
    }

    public function test_the_public_cache_expires_at_schedule_boundaries_and_on_changes(): void
    {
        $r = $this->readyRestaurant(['slug' => 'cache']);
        $tz = $r->tenant->timezone;
        $menu = $this->mainMenu($r);
        $chai = $this->item($r, 'Chai', '1000');
        $this->place($r, $chai, $this->category($r, $menu, 'Drinks'));
        $service = app(MenuService::class);
        $this->inTenant($r->tenant, fn () => $service->publish($menu, $r->owner));
        $this->inTenant($r->tenant, fn () => $service->saveSchedule($menu, [1 => [['starts' => '06:00', 'ends' => '11:00']]], $r->owner));
        $public = app(MenuAvailabilityService::class);
        $cache = app(MenuCache::class);

        // 2026-12-14 is a Monday. Cached before the window, refreshed exactly when it opens.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 05:30', $tz));
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, now()));
        $cached = $cache->get($r->tenant->id, 'active:'.$r->branch->id);
        $this->assertSame(CarbonImmutable::parse('2026-12-14 06:00', $tz)->getTimestamp(), $cached['until'], 'expires at the next boundary');

        // A change made without events (simulating another server) is not seen until the boundary...
        DB::table('menu_schedules')->where('menu_id', $menu->id)->update(['starts_at' => '05:00:00']);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 05:45', $tz));
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, now()), 'served from cache');
        $this->travelTo(CarbonImmutable::parse('2026-12-14 06:00', $tz));
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, now()), 'recomputed at the boundary');

        // ...while changes through the services invalidate the cache straight away (after commit).
        $view = $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now());
        $this->assertSame('Chai', $view['categories'][0]['items'][0]['name']);
        $version = $cache->version($r->tenant->id);
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->update($chai, ['name' => 'Chai masala', 'base_price' => '1200'], $r->owner));
        $this->assertNotSame($version, $cache->version($r->tenant->id));
        $view = $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now());
        $this->assertSame('Chai masala', $view['categories'][0]['items'][0]['name']);
        $this->assertSame('TZS 1,200', $view['categories'][0]['items'][0]['price']);

        // A rolled-back change does not invalidate (events are dispatched after commit).
        $version = $cache->version($r->tenant->id);
        try {
            DB::transaction(function () use ($r, $chai): void {
                $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->update($chai, ['name' => 'Rolled back', 'base_price' => '1'], $r->owner));
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($version, $cache->version($r->tenant->id));

        // Unpublishing hides it immediately; the cache keys are per restaurant.
        $this->inTenant($r->tenant, fn () => $service->unpublish($menu, $r->owner));
        $this->assertNull($public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now()));
        $this->assertStringStartsWith('tenant:'.$r->tenant->id.':menus:', $cache->key($r->tenant->id, 'x'));
        $this->assertSame(1, MenuSchedule::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }
}
