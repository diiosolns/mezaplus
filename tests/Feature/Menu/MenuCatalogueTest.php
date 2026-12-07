<?php

namespace Tests\Feature\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Media\MediaAsset;
use App\Models\Menu\DietaryTag;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemImage;
use App\Models\Menu\ModifierGroup;
use App\Services\Billing\FeatureAccessService;
use App\Services\Menu\DietaryTagService;
use App\Services\Menu\MenuAvailabilityService;
use App\Services\Menu\MenuCategoryService;
use App\Services\Menu\MenuItemService;
use App\Services\Menu\MenuService;
use App\Services\Menu\ModifierGroupService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Categories, the item library, links, quota and photos (SRS §04, §07.4, ADR-0016). */
class MenuCatalogueTest extends TestCase
{
    use BuildsMenus, RefreshDatabase;

    private function rule(\Closure $action, $r, ?string $field = null): MenuRuleViolation
    {
        try {
            $this->inTenant($r->tenant, $action);
        } catch (MenuRuleViolation $e) {
            if ($field !== null) {
                $this->assertSame($field, $e->field);
            }

            return $e;
        }
        $this->fail('Expected a menu rule violation');
    }

    public function test_categories_are_two_levels_deep_without_cycles(): void
    {
        $r = $this->readyRestaurant(['slug' => 'cats']);
        $menu = $this->mainMenu($r);
        $categories = app(MenuCategoryService::class);
        $food = $this->category($r, $menu, 'Food');
        $grill = $this->category($r, $menu, 'Grill', ['parent' => $food->public_id]);

        $this->rule(fn () => $categories->create($menu, ['name' => 'Too deep', 'parent' => $grill->public_id], $r->owner), $r, 'parent');
        $this->rule(fn () => $categories->update($food, ['name' => 'Food', 'parent' => $food->public_id], $r->owner), $r, 'parent');
        $this->rule(fn () => $categories->update($food, ['name' => 'Food', 'parent' => $grill->public_id], $r->owner), $r, 'parent');

        // A parent must be in the same menu.
        $other = $this->inTenant($r->tenant, fn () => app(MenuService::class)->create(['name' => 'Drinks'], $r->owner));
        $otherTop = $this->category($r, $other, 'Soft');
        $this->rule(fn () => $categories->create($menu, ['name' => 'Mixed', 'parent' => $otherTop->public_id], $r->owner), $r, 'parent');

        // The database refuses a parent from another menu even without the service.
        $this->expectException(QueryException::class);
        DB::table('menu_categories')->where('id', $grill->id)->update(['parent_id' => $otherTop->id]);
    }

    public function test_category_order_delete_and_slug_rules(): void
    {
        $r = $this->readyRestaurant(['slug' => 'cat-order']);
        $menu = $this->mainMenu($r);
        $categories = app(MenuCategoryService::class);
        $a = $this->category($r, $menu, 'Starters');
        $b = $this->category($r, $menu, 'Mains');
        $c = $this->category($r, $menu, 'Desserts');
        $sub = $this->category($r, $menu, 'Ice cream', ['parent' => $c->public_id]);

        $this->inTenant($r->tenant, fn () => $categories->reorder($menu, null, [$c->public_id, $a->public_id], $r->owner));
        $order = $this->inTenant($r->tenant, fn () => MenuCategory::query()->whereNull('parent_id')->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(['Desserts', 'Starters', 'Mains'], $order, 'ids not listed keep their relative order at the end');
        $this->inTenant($r->tenant, fn () => $categories->move($b, -1, $r->owner));
        $this->assertSame(['Desserts', 'Mains', 'Starters'], $this->inTenant($r->tenant, fn () => MenuCategory::query()->whereNull('parent_id')->orderBy('sort_order')->pluck('name')->all()));

        $this->rule(fn () => $categories->delete($c, $r->owner), $r);
        $this->inTenant($r->tenant, fn () => $categories->delete($sub, $r->owner));
        $this->inTenant($r->tenant, fn () => $categories->delete($c, $r->owner));

        $twin = $this->category($r, $menu, 'Starters!');
        $this->assertSame('starters-2', $twin->slug, 'slugs stay unique per menu');
        $this->assertNotNull($this->inTenant($r->tenant, fn () => app(MenuService::class)->create(['name' => 'Evening'], $r->owner)));
    }

    public function test_the_same_item_appears_in_several_menus_and_categories(): void
    {
        $r = $this->readyRestaurant(['slug' => 'shared-item']);
        $breakfast = $this->mainMenu($r);
        $lunch = $this->inTenant($r->tenant, fn () => app(MenuService::class)->create(['name' => 'Lunch'], $r->owner));
        $hot = $this->category($r, $breakfast, 'Hot drinks');
        $drinks = $this->category($r, $lunch, 'Drinks');
        $chai = $this->item($r, 'Chai', '1500');
        $this->place($r, $chai, $hot);
        $this->place($r, $chai, $drinks);
        $this->place($r, $chai, $drinks); // idempotent

        foreach ([$breakfast, $lunch] as $menu) {
            $this->inTenant($r->tenant, fn () => app(MenuService::class)->publish($menu, $r->owner));
        }
        $public = app(MenuAvailabilityService::class);
        foreach ([$breakfast, $lunch] as $menu) {
            $view = $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now());
            $this->assertSame('Chai', $view['categories'][0]['items'][0]['name']);
            $this->assertSame(1, $view['item_count']);
        }

        // One edit shows everywhere; one item uses one place in the plan.
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->update($chai, ['name' => 'Chai ya tangawizi', 'base_price' => '2000'], $r->owner));
        foreach ([$breakfast, $lunch] as $menu) {
            $this->assertSame('Chai ya tangawizi', $public->publicMenu($r->tenant, $menu->public_id, $r->branch, 'en', now())['categories'][0]['items'][0]['name']);
        }
        $this->assertSame(1, app(FeatureAccessService::class)->usage($r->tenant, MenuItemService::LIMIT));

        // Removing it from one category leaves the other.
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->unplace($chai, $hot, $r->owner));
        $this->assertSame([], $public->publicMenu($r->tenant, $breakfast->public_id, $r->branch, 'en', now())['categories']);
        $this->assertSame(1, $public->publicMenu($r->tenant, $lunch->public_id, $r->branch, 'en', now())['item_count']);
    }

    public function test_cross_tenant_links_are_refused_by_the_service_and_the_database(): void
    {
        $a = $this->readyRestaurant(['slug' => 'tenant-a']);
        $b = $this->readyRestaurant(['slug' => 'tenant-b']);
        $bCategory = $this->category($b, $this->mainMenu($b), 'B food');
        $bTag = $this->inTenant($b->tenant, fn () => app(DietaryTagService::class)->all()->first());
        $bGroup = $this->inTenant($b->tenant, fn () => app(ModifierGroupService::class)->save(null, ['name' => 'Sauce', 'options' => [['name' => 'Chilli']]], $b->owner));
        $aItem = $this->item($a, 'A dish');
        $items = app(MenuItemService::class);

        $this->rule(fn () => app(MenuItemService::class)->update($aItem, ['name' => 'A dish', 'base_price' => '1', 'categories' => [$bCategory->public_id]], $a->owner), $a, 'categories');
        $this->rule(fn () => app(MenuItemService::class)->update($aItem, ['name' => 'A dish', 'base_price' => '1', 'dietary_tags' => [(string) $bTag->id]], $a->owner), $a, 'dietary_tags');
        $this->rule(fn () => app(MenuItemService::class)->update($aItem, ['name' => 'A dish', 'base_price' => '1', 'modifier_groups' => [$bGroup->public_id]], $a->owner), $a, 'modifier_groups');

        // Composite (tenant_id, id) foreign keys: a pivot row can never join two restaurants.
        foreach ([
            ['menu_item_categories', ['tenant_id' => $a->tenant->id, 'menu_item_id' => $aItem->id, 'category_id' => $bCategory->id, 'sort_order' => 1]],
            ['menu_item_dietary_tags', ['tenant_id' => $a->tenant->id, 'menu_item_id' => $aItem->id, 'dietary_tag_id' => $bTag->id]],
            ['menu_item_modifier_groups', ['tenant_id' => $a->tenant->id, 'menu_item_id' => $aItem->id, 'modifier_group_id' => $bGroup->id, 'sort_order' => 1]],
            ['menu_branches', ['tenant_id' => $a->tenant->id, 'menu_id' => $this->mainMenu($a)->id, 'branch_id' => $b->branch->id]],
            ['menu_item_branches', ['tenant_id' => $a->tenant->id, 'menu_item_id' => $aItem->id, 'branch_id' => $b->branch->id, 'is_available' => false]],
        ] as [$table, $row]) {
            try {
                DB::transaction(fn () => DB::table($table)->insert($row + ['created_at' => now(), 'updated_at' => now()]));
                $this->fail("$table accepted a cross-tenant row");
            } catch (QueryException $e) {
                $this->assertSame(1452, (int) ($e->errorInfo[1] ?? 0), $table);
            }
        }

        // Another restaurant's menu, item and group are not found through routes either.
        $this->actingAs($a->owner);
        $this->get($this->tenantUrl($a->tenant, 'menus/'.$this->mainMenu($b)->public_id))->assertNotFound();
        $bItem = $this->item($b, 'B dish');
        $this->get($this->tenantUrl($a->tenant, 'menu-items/'.$bItem->public_id.'/edit'))->assertNotFound();
        $this->get($this->tenantUrl($a->tenant, 'modifier-groups/'.$bGroup->public_id.'/edit'))->assertNotFound();
    }

    public function test_item_rules_variants_and_links(): void
    {
        $r = $this->readyRestaurant(['slug' => 'item-rules']);
        $items = app(MenuItemService::class);
        $this->rule(fn () => app(MenuItemService::class)->create(['name' => 'Free', 'base_price' => '-5'], $r->owner), $r, 'base_price');
        $this->rule(fn () => app(MenuItemService::class)->create(['name' => 'Huge', 'base_price' => '100000000.01'], $r->owner), $r, 'base_price');
        $this->rule(fn () => app(MenuItemService::class)->create(['name' => 'Slow', 'base_price' => '1', 'preparation_minutes' => '241'], $r->owner), $r, 'preparation_minutes');
        $this->rule(fn () => app(MenuItemService::class)->create(['name' => 'Sizes', 'base_price' => '1', 'variants' => [['name' => 'Big', 'price' => '2'], ['name' => 'big', 'price' => '3']]], $r->owner), $r, 'variants');

        $item = $this->item($r, 'Juice', '3,000', [
            'description' => 'Fresh', 'preparation_minutes' => '5', 'is_featured' => '1',
            'variants' => [['name' => 'Small', 'price' => '2500'], ['name' => 'Large', 'price' => '4000', 'translations' => ['sw' => 'Kubwa']]],
            'allergens' => ['milk'], 'dietary_tags' => [(string) $this->inTenant($r->tenant, fn () => DietaryTag::query()->where('code', 'vegan')->value('id'))],
        ]);
        $item = $this->inTenant($r->tenant, fn () => $item->fresh(['variants', 'allergens', 'dietaryTags']));
        $this->assertSame('3000.00', (string) $item->base_price);
        $this->assertSame('TZS', $item->currency);
        $this->assertTrue($item->is_featured);
        $this->assertSame(['Small', 'Large'], $item->variants->pluck('name')->all());
        $this->assertSame('Kubwa', $item->variants[1]->translatedName('sw'));
        $this->assertSame('Large', $item->variants[1]->translatedName('en'));
        $this->assertSame(['milk'], $item->allergens->pluck('code')->all());
        $this->assertSame(['vegan'], $item->dietaryTags->pluck('code')->all());

        // Updating keeps variant identity, removes dropped ones.
        $large = $item->variants[1];
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->update($item, ['name' => 'Juice', 'base_price' => '3000', 'variants' => [['public_id' => $large->public_id, 'name' => 'Large', 'price' => '4500']]], $r->owner));
        $variants = $this->inTenant($r->tenant, fn () => $item->variants()->get());
        $this->assertSame([$large->public_id], $variants->pluck('public_id')->all());

        // Duplicate: hidden copy with links and sizes.
        $copy = $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->duplicate($item, $r->owner)->load(['variants', 'allergens']));
        $this->assertSame(MenuItemStatus::Hidden, $copy->status);
        $this->assertSame('Juice (copy)', $copy->name);
        $this->assertCount(1, $copy->variants);
        $this->assertSame(['milk'], $copy->allergens->pluck('code')->all());
        $this->assertNotSame($item->slug, $copy->slug);

        // Delete only after archiving.
        $this->rule(fn () => app(MenuItemService::class)->delete($copy, $r->owner), $r);
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($copy, MenuItemStatus::Archived, $r->owner));
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->delete($copy, $r->owner));
        $this->assertNull($this->inTenant($r->tenant, fn () => MenuItem::query()->find($copy->id)));
    }

    public function test_item_quota_is_enforced_on_create_duplicate_and_restore(): void
    {
        $r = $this->readyRestaurant(['slug' => 'quota']);
        $this->setItemLimit($r, 2);

        $one = $this->item($r, 'One');
        $two = $this->item($r, 'Two', '1', ['variants' => [['name' => 'A', 'price' => '1'], ['name' => 'B', 'price' => '2']]]);
        foreach ([fn () => $this->item($r, 'Three'), fn () => $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->duplicate($one, $r->owner))] as $attempt) {
            try {
                app()->forgetScopedInstances();
                $attempt();
                $this->fail('over the item limit');
            } catch (QuotaExceeded $e) {
                $this->assertSame(2, $e->limit);
            }
        }

        // Archiving frees a place; restoring needs one.
        app()->forgetScopedInstances();
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($two, MenuItemStatus::Archived, $r->owner));
        $three = $this->item($r, 'Three');
        try {
            app()->forgetScopedInstances();
            $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($two, MenuItemStatus::Active, $r->owner));
            $this->fail('restored over the limit');
        } catch (QuotaExceeded) {
            $this->assertSame(MenuItemStatus::Archived, $this->inTenant($r->tenant, fn () => $two->fresh()->status));
        }

        // Through the UI the owner sees a friendly error.
        $this->actingAs($r->owner)->patch($this->tenantUrl($r->tenant, 'menu-items/'.$two->public_id.'/status'), ['status' => 'active'])
            ->assertSessionHas('error');
        $this->assertNotNull($three);
    }

    public function test_item_photos_are_resized_limited_and_cleaned_up(): void
    {
        Storage::fake('local');
        $r = $this->readyRestaurant(['slug' => 'photos']);
        $item = $this->item($r, 'Samaki', '12000');
        $this->actingAs($r->owner);
        $url = $this->tenantUrl($r->tenant, 'menu-items/'.$item->public_id.'/images');

        $this->post($url, ['image' => $this->photo(300, 200)])->assertSessionHasErrorsIn('images', 'image');
        $this->post($url, ['image' => $this->photo(2400, 1800), 'alt_text' => 'Grilled fish'])->assertSessionMissing('errors');
        for ($i = 0; $i < 3; $i++) {
            $this->post($url, ['image' => $this->photo()])->assertSessionMissing('errors');
        }
        $this->post($url, ['image' => $this->photo()])->assertSessionHasErrorsIn('images', 'image');

        $images = $this->inTenant($r->tenant, fn () => MenuItemImage::query()->where('menu_item_id', $item->id)->with('media')->orderBy('sort_order')->get());
        $this->assertCount(4, $images);
        $this->assertTrue($images[0]->is_primary);
        $this->assertSame(1, $images->where('is_primary', true)->count());
        $this->assertLessThanOrEqual(1200, $images[0]->media->width);
        $this->assertLessThanOrEqual(1200, $images[0]->media->height);
        $this->assertSame('Grilled fish', $images[0]->media->alt_text);

        // Primary moves to the next photo when the main one is removed.
        $this->delete($this->tenantUrl($r->tenant, 'menu-items/'.$item->public_id.'/images/'.$images[0]->id))->assertSessionHas('status');
        Storage::disk('local')->assertMissing($images[0]->media->path);
        $this->assertTrue($this->inTenant($r->tenant, fn () => $images[1]->fresh()->is_primary));
        $this->post($this->tenantUrl($r->tenant, 'menu-items/'.$item->public_id.'/images/'.$images[2]->id.'/primary'))->assertSessionHas('status');
        $this->assertTrue($this->inTenant($r->tenant, fn () => $images[2]->fresh()->is_primary));
        $this->assertFalse($this->inTenant($r->tenant, fn () => $images[1]->fresh()->is_primary));

        // Another item's photo cannot be reached through this item.
        $other = $this->item($r, 'Other');
        $this->delete($this->tenantUrl($r->tenant, 'menu-items/'.$other->public_id.'/images/'.$images[1]->id))->assertNotFound();

        // Deleting the item deletes its files.
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($item, MenuItemStatus::Archived, $r->owner));
        $this->delete($this->tenantUrl($r->tenant, 'menu-items/'.$item->public_id))->assertRedirect();
        $this->assertSame(0, MediaAsset::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$r->tenant->public_id));

        // Category image: one per category, replaced on upload.
        $menu = $this->mainMenu($r);
        $cat = $this->category($r, $menu, 'Seafood');
        $catUrl = $this->tenantUrl($r->tenant, 'menus/'.$menu->public_id.'/categories/'.$cat->public_id.'/image');
        $this->post($catUrl, ['image' => $this->photo()])->assertSessionMissing('errors');
        $this->post($catUrl, ['image' => $this->photo()])->assertSessionMissing('errors');
        $this->assertSame(1, MediaAsset::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
        $this->delete($catUrl)->assertSessionHas('status');
        $this->assertSame(0, MediaAsset::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }

    public function test_modifier_groups_and_dietary_tags(): void
    {
        $r = $this->readyRestaurant(['slug' => 'mods']);
        $groups = app(ModifierGroupService::class);
        $this->rule(fn () => $groups->save(null, ['name' => 'Empty', 'options' => []], $r->owner), $r, 'options');
        $this->rule(fn () => $groups->save(null, ['name' => 'Bad', 'min_selection' => 2, 'max_selection' => 1, 'options' => [['name' => 'A'], ['name' => 'B']]], $r->owner), $r, 'max_selection');
        $this->rule(fn () => $groups->save(null, ['name' => 'Bad', 'max_selection' => 3, 'options' => [['name' => 'A'], ['name' => 'B']]], $r->owner), $r, 'max_selection');

        $sauce = $this->inTenant($r->tenant, fn () => $groups->save(null, [
            'name' => 'Sauce', 'translations' => ['sw' => 'Mchuzi'], 'min_selection' => 0, 'max_selection' => 2,
            'options' => [['name' => 'Chilli', 'additional_price' => '500'], ['name' => 'Garlic'], ['name' => '', 'additional_price' => '']],
        ], $r->owner)->load('options'));
        $this->assertSame(['Chilli', 'Garlic'], $sauce->options->pluck('name')->all());
        $this->assertSame('0.00', (string) $sauce->options[1]->additional_price);
        $this->assertSame('Mchuzi', $sauce->translatedName('sw'));

        $item = $this->item($r, 'Chips', '3000', ['modifier_groups' => [$sauce->public_id]]);
        $this->rule(fn () => $groups->delete($sauce, $r->owner), $r);
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->update($item, ['name' => 'Chips', 'base_price' => '3000', 'modifier_groups' => []], $r->owner));
        $this->inTenant($r->tenant, fn () => $groups->delete($sauce, $r->owner));
        $this->assertNull($this->inTenant($r->tenant, fn () => ModifierGroup::query()->find($sauce->id)));

        // Default tags exist from registration; custom tags can be added and removed.
        $codes = $this->inTenant($r->tenant, fn () => DietaryTag::query()->where('is_default', true)->pluck('code')->sort()->values()->all());
        $this->assertSame(['gluten_free', 'halal', 'spicy', 'vegan', 'vegetarian'], $codes);
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'dietary-tags'), ['tag_name' => 'Vegan'])->assertSessionHasErrorsIn('tags', 'tag_name');
        $this->post($this->tenantUrl($r->tenant, 'dietary-tags'), ['tag_name' => 'Sugar free', 'tag_translations' => ['sw' => 'Bila sukari']])->assertSessionMissing('errors')->assertSessionHas('status');
        $custom = $this->inTenant($r->tenant, fn () => DietaryTag::query()->where('is_default', false)->firstOrFail());
        $this->assertSame('Bila sukari', $custom->label('sw'));
        $default = $this->inTenant($r->tenant, fn () => DietaryTag::query()->where('is_default', true)->firstOrFail());
        $this->delete($this->tenantUrl($r->tenant, 'dietary-tags/'.$default->id))->assertSessionHas('error');
        $this->delete($this->tenantUrl($r->tenant, 'dietary-tags/'.$custom->id))->assertSessionHas('status');
    }
}
