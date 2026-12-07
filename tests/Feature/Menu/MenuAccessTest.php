<?php

namespace Tests\Feature\Menu;

use App\Livewire\Tenant\Menu\AvailabilityManager;
use App\Livewire\Tenant\Menu\CategorySorter;
use App\Livewire\Tenant\Menu\MenuBuilder;
use App\Livewire\Tenant\Menu\MenuItemForm;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemBranch;
use App\Models\Menu\MenuItemCategory;
use App\Services\Menu\MenuService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Menu permissions, branch scope and the menu screens (SRS §08, §10.3, ADR-0016). */
class MenuAccessTest extends TestCase
{
    use BuildsMenus, RefreshDatabase;

    private function livewireAs($r, $user, $membership = null)
    {
        app(TenantContext::class)->set($r->tenant, $membership ?? $r->membership);

        return Livewire::actingAs($user);
    }

    public function test_every_menu_screen_renders_for_the_owner(): void
    {
        $r = $this->readyRestaurant(['slug' => 'screens']);
        $menu = $this->mainMenu($r);
        $cat = $this->category($r, $menu, 'Drinks');
        $item = $this->item($r, 'Chai', '1000', ['variants' => [['name' => 'Cup', 'price' => '1000']]]);
        $this->place($r, $item, $cat);
        $this->actingAs($r->owner);

        foreach (['menus', 'menus/'.$menu->public_id, 'menus/'.$menu->public_id.'/preview', 'menus/'.$menu->public_id.'/preview?lang=sw&branch='.$r->branch->public_id,
            'menu-items', 'menu-items?status=archived', 'menu-items/create', 'menu-items/'.$item->public_id.'/edit',
            'menu-availability', 'modifier-groups', 'modifier-groups/create'] as $path) {
            $this->get($this->tenantUrl($r->tenant, $path))->assertOk();
        }
        $this->get($this->tenantUrl($r->tenant, 'menus'))->assertSee($menu->name);
        $this->get($this->tenantUrl($r->tenant, 'dashboard'))->assertSee(__('Menus'));
        $this->get($this->tenantUrl($r->tenant, 'menus/'.$menu->public_id.'/preview?lang=sw'))->assertSee('Chai')->assertSee('TZS 1,000');
    }

    public function test_permissions_and_branch_scope(): void
    {
        $r = $this->readyRestaurant(['slug' => 'perms']);
        $menu = $this->mainMenu($r);
        $item = $this->item($r, 'Chai', '1000');
        $airport = $this->addBranch($r->tenant, 'Airport');

        // Waiters have no menu permissions.
        $waiter = $this->addMember($r->tenant, 'waiter');
        $this->actingAs($waiter->user);
        $this->get($this->tenantUrl($r->tenant, 'menus'))->assertForbidden();
        $this->get($this->tenantUrl($r->tenant, 'menu-items'))->assertForbidden();
        $this->post($this->tenantUrl($r->tenant, 'menus'), ['name' => 'X'])->assertForbidden();

        // Menu managers manage menus but cannot reach other modules.
        $menuManager = $this->addMember($r->tenant, 'menu_manager');
        $this->actingAs($menuManager->user);
        $this->post($this->tenantUrl($r->tenant, 'menus'), ['name' => 'Specials'])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($this->tenantUrl($r->tenant, 'menu-items/'.$item->public_id.'/edit'))->assertOk();
        $this->get($this->tenantUrl($r->tenant, 'branches'))->assertForbidden();

        // A branch manager limited to one branch: may view menus and set availability at
        // that branch, but not edit shared menus or items.
        $manager = $this->limitToBranches($this->addMember($r->tenant, 'branch_manager'), [$airport]);
        $this->actingAs($manager->user);
        $this->get($this->tenantUrl($r->tenant, 'menus'))->assertOk()->assertDontSee(__('Create menu'));
        $this->get($this->tenantUrl($r->tenant, 'menu-items/'.$item->public_id.'/edit'))->assertForbidden();
        $this->put($this->tenantUrl($r->tenant, 'menus/'.$menu->public_id), ['name' => 'Hacked'])->assertForbidden();
        $this->post($this->tenantUrl($r->tenant, 'menus/'.$menu->public_id.'/publish'))->assertForbidden();
        $this->get($this->tenantUrl($r->tenant, 'menu-availability'))->assertOk()->assertSee('Airport')->assertDontSee($r->branch->name.'</option>', false);

        $this->livewireAs($r, $manager->user, $manager)->test(AvailabilityManager::class)
            ->assertSet('branch', $airport->public_id)
            ->call('toggleItem', $item->public_id)
            ->call('saveItemPrice', $item->public_id, '1500');
        $row = $this->inTenant($r->tenant, fn () => MenuItemBranch::query()->where('menu_item_id', $item->id)->firstOrFail());
        $this->assertSame([$airport->id, false, '1500.00'], [$row->branch_id, $row->is_available, (string) $row->price_override]);

        // The browser cannot switch the component to a branch outside the member's scope.
        $this->livewireAs($r, $manager->user, $manager)->test(AvailabilityManager::class)
            ->set('branch', $r->branch->public_id)->assertForbidden();
    }

    public function test_livewire_category_sorter_and_builder(): void
    {
        $r = $this->readyRestaurant(['slug' => 'lw-builder']);
        $menu = $this->mainMenu($r);
        $chai = $this->item($r, 'Chai', '1000');
        $kahawa = $this->item($r, 'Kahawa', '1500');

        $sorter = $this->livewireAs($r, $r->owner)->test(CategorySorter::class, ['menu' => $menu])
            ->call('create')->set('name', 'Drinks')->set('translations.sw.name', 'Vinywaji')->call('save')->assertHasNoErrors()
            ->call('create')->set('name', 'Food')->call('save')->assertHasNoErrors();
        [$drinks, $food] = $this->inTenant($r->tenant, fn () => MenuCategory::query()->orderBy('sort_order')->get()->all());
        $sorter->call('create', $drinks->public_id)->set('name', 'Hot')->call('save')->assertHasNoErrors()
            ->call('reorder', null, [$food->public_id, $drinks->public_id])
            ->call('edit', $drinks->public_id)->set('parent', $food->public_id)->call('save')->assertHasErrors('parent');
        $this->assertSame(['Food', 'Drinks'], $this->inTenant($r->tenant, fn () => MenuCategory::query()->whereNull('parent_id')->orderBy('sort_order')->pluck('name')->all()));
        $this->assertSame('Vinywaji', $this->inTenant($r->tenant, fn () => $drinks->translations()->value('name')));

        $this->livewireAs($r, $r->owner)->test(MenuBuilder::class, ['menu' => $menu])
            ->call('select', $drinks->public_id)
            ->set('search', 'Ch')->assertSee('Chai')->assertDontSee('Kahawa')
            ->call('add', $chai->public_id)->call('add', $kahawa->public_id)
            ->call('reorder', [$kahawa->public_id, $chai->public_id])
            ->call('move', $chai->public_id, 'up')
            ->call('remove', $kahawa->public_id);
        $this->assertSame([$chai->id], $this->inTenant($r->tenant, fn () => MenuItemCategory::query()->where('category_id', $drinks->id)->pluck('menu_item_id')->all()));

        // Branch-scoped staff can open the builder but not change it.
        $manager = $this->limitToBranches($this->addMember($r->tenant, 'branch_manager'), [$r->branch]);
        $this->livewireAs($r, $manager->user, $manager)->test(MenuBuilder::class, ['menu' => $menu])
            ->call('select', $drinks->public_id)->call('remove', $chai->public_id)->assertForbidden();
    }

    public function test_livewire_item_form_creates_and_edits_items(): void
    {
        $r = $this->readyRestaurant(['slug' => 'lw-item']);
        $cat = $this->category($r, $this->mainMenu($r), 'Mains');

        $this->livewireAs($r, $r->owner)->test(MenuItemForm::class)
            ->set('name', '')->set('base_price', 'abc')->call('save')->assertHasErrors(['name'])
            ->set('name', 'Pilau')->set('base_price', 'abc')->call('save')->assertHasErrors(['base_price'])
            ->set('base_price', '8000')->set('description', 'Spiced rice')->set('preparation_minutes', '20')
            ->set('translations.sw.name', 'Pilau ya nyama')->set('categories', [$cat->public_id])->set('allergens', ['sesame'])
            ->call('addVariant')->set('variants.0.name', 'Half')->set('variants.0.price', '5000')
            ->call('save')->assertHasNoErrors()->assertRedirect();

        $item = $this->inTenant($r->tenant, fn () => MenuItem::query()->where('name', 'Pilau')->with(['variants', 'categories', 'allergens', 'translations'])->firstOrFail());
        $this->assertSame('8000.00', (string) $item->base_price);
        $this->assertSame(20, $item->preparation_minutes);
        $this->assertSame([$cat->id], $item->categories->modelKeys());
        $this->assertSame(['Half'], $item->variants->pluck('name')->all());
        $this->assertSame('Pilau ya nyama', $item->translations->firstWhere('locale', 'sw')->name);

        $this->livewireAs($r, $r->owner)->test(MenuItemForm::class, ['item' => $item])
            ->assertSet('name', 'Pilau')->assertSet('variants.0.name', 'Half')
            ->set('is_featured', true)->call('removeVariant', 0)->call('save')->assertHasNoErrors();
        $item = $this->inTenant($r->tenant, fn () => $item->fresh(['variants']));
        $this->assertTrue($item->is_featured);
        $this->assertCount(0, $item->variants);

        // Publishing through the builder page now works.
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'menus/'.$this->mainMenu($r)->public_id.'/publish'))->assertSessionHas('status');
        $this->assertSame('published', $this->mainMenu($r)->status->value);
        $this->assertNotNull(app(MenuService::class));
    }
}
