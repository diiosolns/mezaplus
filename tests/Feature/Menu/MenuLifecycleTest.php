<?php

namespace Tests\Feature\Menu;

use App\Enums\Tenancy\MenuStatus;
use App\Events\Menu\MenuPublished;
use App\Exceptions\Menu\MenuNotPublishable;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Services\Menu\MenuAvailabilityService;
use App\Services\Menu\MenuCategoryService;
use App\Services\Menu\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** SRS §04 menu lifecycle (ADR-0016): draft → published → archived, publish checks, public query. */
class MenuLifecycleTest extends TestCase
{
    use BuildsMenus, RefreshDatabase;

    private function service(): MenuService
    {
        return app(MenuService::class);
    }

    public function test_owner_publishes_a_complete_bilingual_menu_through_the_ui(): void
    {
        $r = $this->readyRestaurant(['slug' => 'bilingual']);
        $this->actingAs($r->owner);

        $this->post($this->tenantUrl($r->tenant, 'menus'), [
            'name' => 'Lunch', 'description' => 'Served from noon',
            'translations' => ['sw' => ['name' => 'Chakula cha mchana', 'description' => 'Kuanzia saa sita']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $menu = $this->inTenant($r->tenant, fn () => Menu::query()->where('name', 'Lunch')->with('translations')->firstOrFail());
        $this->assertSame(MenuStatus::Draft, $menu->status);
        $this->assertSame('Chakula cha mchana', $menu->translations->firstWhere('locale', 'sw')->name);

        $mains = $this->category($r, $menu, 'Mains', ['translations' => ['sw' => ['name' => 'Vyakula vikuu']]]);
        $pilau = $this->item($r, 'Pilau', '8000', ['translations' => ['sw' => ['name' => 'Pilau ya nyama']]]);
        $this->place($r, $pilau, $mains);

        Event::fake([MenuPublished::class]);
        $this->post($this->tenantUrl($r->tenant, 'menus/'.$menu->public_id.'/publish'))->assertSessionHas('status');
        Event::assertDispatched(MenuPublished::class, fn (MenuPublished $e) => $e->menuId === $menu->id);

        $menu = $this->inTenant($r->tenant, fn () => $menu->fresh());
        $this->assertSame(MenuStatus::Published, $menu->status);
        $this->assertNotNull($menu->published_at);

        $public = app(MenuAvailabilityService::class);
        $sw = $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'sw', now());
        $this->assertSame('Chakula cha mchana', $sw['name']);
        $this->assertSame('Vyakula vikuu', $sw['categories'][0]['name']);
        $this->assertSame('Pilau ya nyama', $sw['categories'][0]['items'][0]['name']);
        $en = $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now());
        $this->assertSame('Pilau', $en['categories'][0]['items'][0]['name']);
        $this->assertSame('TZS 8,000', $en['categories'][0]['items'][0]['price']);
    }

    public function test_publish_is_refused_until_the_menu_and_restaurant_are_complete(): void
    {
        $r = $this->registerTenant(['slug' => 'incomplete']); // no contact, no hours
        $menu = $this->mainMenu($r);

        $check = $this->inTenant($r->tenant, fn () => $this->service()->publishCheck($menu));
        $this->assertFalse($check->publishable());
        $this->assertContains(__('Add at least one visible category with at least one active item.'), $check->problems);
        $this->assertContains(__('Phone number or email for customers'), $check->problems);

        try {
            $this->inTenant($r->tenant, fn () => $this->service()->publish($menu, $r->owner));
            $this->fail('published an incomplete menu');
        } catch (MenuNotPublishable $e) {
            $this->assertNotEmpty($e->problems);
        }

        // A hidden category or a hidden item does not count as visible content.
        $r = $this->readyRestaurant(['slug' => 'hidden-only']);
        $menu = $this->mainMenu($r);
        $drinks = $this->category($r, $menu, 'Drinks', ['status' => 'hidden']);
        $this->place($r, $this->item($r, 'Juice'), $drinks);
        $food = $this->category($r, $menu, 'Food');
        $this->place($r, $this->item($r, 'Chips', '3000', ['status' => 'hidden']), $food);
        $this->assertFalse($this->inTenant($r->tenant, fn () => $this->service()->publishCheck($menu))->publishable());

        // A subcategory under a hidden parent is not visible either.
        $sub = $this->category($r, $menu, 'Fresh', ['parent' => $drinks->public_id]);
        $this->place($r, $this->item($r, 'Passion'), $sub);
        $this->assertFalse($this->inTenant($r->tenant, fn () => $this->service()->publishCheck($menu))->publishable());

        $this->inTenant($r->tenant, fn () => app(MenuCategoryService::class)->update($drinks, ['name' => 'Drinks', 'status' => 'active'], $r->owner));
        $check = $this->inTenant($r->tenant, fn () => $this->service()->publishCheck($menu));
        $this->assertTrue($check->publishable());
        $this->assertNotEmpty($check->warnings, 'missing Swahili names are a warning, not a blocker');
    }

    public function test_drafts_and_archived_menus_are_hidden_from_the_public_query(): void
    {
        $r = $this->readyRestaurant(['slug' => 'public-q']);
        $menu = $this->mainMenu($r);
        $this->place($r, $this->item($r, 'Chai', '1000'), $this->category($r, $menu, 'Drinks'));
        $public = app(MenuAvailabilityService::class);

        $this->assertNull($public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now()), 'draft');
        $this->assertCount(0, $public->resolve($r->tenant, $r->branch, now()));

        $this->inTenant($r->tenant, fn () => $this->service()->publish($menu, $r->owner));
        $this->assertNotNull($public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now()));
        $this->assertCount(1, $public->resolve($r->tenant, $r->branch, now()));

        $this->inTenant($r->tenant, fn () => $this->service()->archive($menu, $r->owner));
        $this->assertNull($public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now()), 'archived');

        $this->inTenant($r->tenant, fn () => $this->service()->restore($menu, $r->owner));
        $this->assertSame(MenuStatus::Draft, $this->inTenant($r->tenant, fn () => $menu->fresh()->status), 'restore returns to draft');
        $this->assertNull($public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now()));

        // Another restaurant's id is never found through this restaurant.
        $other = $this->readyRestaurant(['slug' => 'public-other']);
        $this->inTenant($r->tenant, fn () => $this->service()->publish($menu, $r->owner));
        $this->assertNull($public->publicMenu($other->tenant, $menu->public_id, $other->branch, 'en', now()));
    }

    public function test_a_suspended_restaurant_shows_no_menus(): void
    {
        $r = $this->readyRestaurant(['slug' => 'suspended']);
        $menu = $this->mainMenu($r);
        $this->place($r, $this->item($r, 'Chai', '1000'), $this->category($r, $menu, 'Drinks'));
        $this->inTenant($r->tenant, fn () => $this->service()->publish($menu, $r->owner));

        $r->tenant->forceFill(['status' => 'suspended'])->save();
        $this->assertCount(0, app(MenuAvailabilityService::class)->resolve($r->tenant->fresh(), $r->branch, now()));
    }

    public function test_unpublish_archive_and_delete_rules(): void
    {
        $r = $this->readyRestaurant(['slug' => 'lifecycle']);
        $menu = $this->mainMenu($r);
        $drinks = $this->category($r, $menu, 'Drinks');
        $item = $this->item($r, 'Chai', '1000');
        $this->place($r, $item, $drinks);
        $this->inTenant($r->tenant, fn () => $this->service()->publish($menu, $r->owner));

        $this->expectRule(fn () => $this->service()->delete($menu, $r->owner), $r, 'published menus cannot be deleted');
        $this->inTenant($r->tenant, fn () => $this->service()->unpublish($menu, $r->owner));
        $this->expectRule(fn () => $this->service()->delete($menu, $r->owner), $r, 'the last menu cannot be deleted');

        $second = $this->inTenant($r->tenant, fn () => $this->service()->create(['name' => 'Drinks'], $r->owner));
        $this->inTenant($r->tenant, fn () => $this->service()->delete($menu, $r->owner));
        $this->inTenant($r->tenant, function () use ($menu, $drinks, $item, $second): void {
            $this->assertNull(Menu::query()->find($menu->id));
            $this->assertNull(MenuCategory::query()->find($drinks->id), 'categories go with the menu');
            $this->assertNotNull($item->fresh(), 'items stay in the library');
            $this->assertNotNull($second->fresh());
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'menu.deleted']);
    }

    public function test_menu_names_and_slugs_are_unique_and_validated(): void
    {
        $r = $this->readyRestaurant(['slug' => 'menu-names']);
        $this->actingAs($r->owner);
        $this->post($this->tenantUrl($r->tenant, 'menus'), ['name' => ''])->assertSessionHasErrors('name');
        $this->post($this->tenantUrl($r->tenant, 'menus'), ['name' => str_repeat('x', 121)])->assertSessionHasErrors('name');
        $this->post($this->tenantUrl($r->tenant, 'menus'), ['name' => 'Main Menu'])->assertSessionHasNoErrors();
        $slugs = $this->inTenant($r->tenant, fn () => Menu::query()->pluck('slug')->all());
        $this->assertSame(count($slugs), count(array_unique($slugs)));
        $this->post($this->tenantUrl($r->tenant, 'menus'), ['name' => '<script>x</script>'])->assertSessionHasNoErrors();
        $this->get($this->tenantUrl($r->tenant, 'menus'))->assertOk()->assertDontSee('<script>x</script>', false)->assertSee('&lt;script&gt;', false);
    }

    private function expectRule(\Closure $action, $r, string $message): void
    {
        try {
            $this->inTenant($r->tenant, $action);
            $this->fail($message);
        } catch (MenuRuleViolation) {
            $this->addToAssertionCount(1);
        }
    }
}
