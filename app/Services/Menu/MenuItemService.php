<?php

namespace App\Services\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Enums\Menu\OptionStatus;
use App\Enums\Restaurant\MediaPurpose;
use App\Events\Menu\MenuItemUpdated;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Media\MediaAsset;
use App\Models\Menu\Allergen;
use App\Models\Menu\DietaryTag;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemAllergen;
use App\Models\Menu\MenuItemCategory;
use App\Models\Menu\MenuItemDietaryTag;
use App\Models\Menu\MenuItemImage;
use App\Models\Menu\MenuItemModifierGroup;
use App\Models\Menu\MenuItemTranslation;
use App\Models\Menu\MenuItemVariant;
use App\Models\Menu\ModifierGroup;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Media\MediaService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * SRS §04 reusable menu items (ADR-0016): details, translations, categories (the same item
 * can sit in several menus), sizes, modifiers, dietary tags, allergens and photos.
 *
 * Plan limit: every item that is not archived counts against menu_items.limit. Creating,
 * duplicating and restoring call FeatureAccessService::reserve() inside the transaction
 * (restaurant row lock), so concurrent requests cannot exceed the limit.
 */
class MenuItemService
{
    public const LIMIT = 'menu_items.limit';

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly MediaService $media,
    ) {}

    /** @param  array<string, mixed>  $data  see attributes() and syncLinks() */
    public function create(array $data, User $actor): MenuItem
    {
        $tenant = $this->context->tenantOrFail('create menu item');
        $attributes = $this->attributes($data);
        $status = $this->status($data['status'] ?? MenuItemStatus::Active->value, [MenuItemStatus::Active, MenuItemStatus::Hidden]);
        $variants = $this->variants((array) ($data['variants'] ?? []));

        try {
            return DB::transaction(function () use ($tenant, $attributes, $status, $variants, $data, $actor): MenuItem {
                $this->features->reserve($tenant, self::LIMIT);

                $item = new MenuItem;
                $item->forceFill($attributes['fields'] + [
                    'slug' => $this->slug($attributes['fields']['name']),
                    'currency' => $tenant->currency,
                    'status' => $status,
                ])->save();
                MenuInput::syncTranslations(MenuItemTranslation::class, 'menu_item_id', $item->id, $attributes['translations']);
                $this->syncLinks($item, $data);
                $this->syncVariants($item, $variants);

                $this->audit->record('menu.item_created', $item, ['name' => $item->name], actor: $actor);
                MenuItemUpdated::dispatch($item->tenant_id, $item->id, 'created');

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MenuRuleViolation(__('Another item has a very similar name. Try a different name.'), 'name');
        }
    }

    /** @param  array<string, mixed>  $data */
    public function update(MenuItem $item, array $data, User $actor): MenuItem
    {
        $attributes = $this->attributes($data);
        $variants = $this->variants((array) ($data['variants'] ?? []));

        return DB::transaction(function () use ($item, $attributes, $variants, $data, $actor): MenuItem {
            $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $fields = $attributes['fields'];
            if (array_key_exists('status', $data) && $locked->status !== MenuItemStatus::Archived) {
                $fields['status'] = $this->status($data['status'], [MenuItemStatus::Active, MenuItemStatus::Hidden]);
            }
            $locked->forceFill($fields);
            $changes = array_keys($locked->getDirty());
            $locked->save();
            MenuInput::syncTranslations(MenuItemTranslation::class, 'menu_item_id', $locked->id, $attributes['translations']);
            $this->syncLinks($locked, $data);
            $this->syncVariants($locked, $variants);

            $this->audit->record('menu.item_updated', $locked, ['changed' => $changes], actor: $actor);
            MenuItemUpdated::dispatch($locked->tenant_id, $locked->id, 'updated');

            return $locked;
        });
    }

    /** Active ↔ hidden, archive (frees a place in the plan) and restore (needs a free place). */
    public function setStatus(MenuItem $item, MenuItemStatus $status, User $actor): MenuItem
    {
        $tenant = $this->context->tenantOrFail('change menu item status');

        return DB::transaction(function () use ($tenant, $item, $status, $actor): MenuItem {
            // Restoring takes a place in the plan: lock the tenant row (reserve) before the item
            // row, in the same order as create(), so concurrent requests cannot deadlock.
            $current = MenuItem::query()->whereKey($item->id)->firstOrFail(['id', 'status'])->status;
            if ($status->countsAgainstLimit() && ! $current->countsAgainstLimit()) {
                $this->features->reserve($tenant, self::LIMIT);
            }
            $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === $status) {
                return $locked;
            }

            $from = $locked->status;
            $locked->forceFill(['status' => $status])->save();
            $this->audit->record('menu.item_status_changed', $locked, ['from' => $from->value, 'to' => $status->value], actor: $actor);
            MenuItemUpdated::dispatch($locked->tenant_id, $locked->id, 'status');

            return $locked;
        });
    }

    /** A hidden copy with the same details, sizes, links and translations (no photos). */
    public function duplicate(MenuItem $item, User $actor): MenuItem
    {
        $tenant = $this->context->tenantOrFail('duplicate menu item');

        return DB::transaction(function () use ($tenant, $item, $actor): MenuItem {
            $this->features->reserve($tenant, self::LIMIT);
            $source = MenuItem::query()->whereKey($item->id)->with(['translations', 'variants'])->firstOrFail();

            $name = mb_substr(__(':name (copy)', ['name' => $source->name]), 0, 150);
            $copy = new MenuItem;
            $copy->forceFill([
                'name' => $name,
                'slug' => $this->slug($name),
                'description' => $source->description,
                'base_price' => $source->base_price,
                'currency' => $source->currency,
                'preparation_minutes' => $source->preparation_minutes,
                'is_featured' => false,
                'status' => MenuItemStatus::Hidden,
            ])->save();

            foreach ($source->translations as $t) {
                $row = new MenuItemTranslation;
                $row->forceFill(['menu_item_id' => $copy->id, 'locale' => $t->locale, 'name' => mb_substr($t->name, 0, 150), 'description' => $t->description])->save();
            }
            foreach ($source->variants as $v) {
                $row = new MenuItemVariant;
                $row->forceFill(['menu_item_id' => $copy->id, 'name' => $v->name, 'translations' => $v->translations, 'price' => $v->price, 'status' => $v->status, 'sort_order' => $v->sort_order])->save();
            }
            foreach ([MenuItemCategory::class => 'category_id', MenuItemDietaryTag::class => 'dietary_tag_id', MenuItemAllergen::class => 'allergen_id', MenuItemModifierGroup::class => 'modifier_group_id'] as $pivot => $column) {
                foreach ($pivot::query()->where('menu_item_id', $source->id)->get() as $link) {
                    $row = new $pivot;
                    $attributes = $link->getAttributes();
                    $row->forceFill(['menu_item_id' => $copy->id, $column => $attributes[$column]] + (isset($attributes['sort_order']) ? ['sort_order' => $attributes['sort_order']] : []))->save();
                }
            }

            $this->audit->record('menu.item_duplicated', $copy, ['from' => $source->public_id], actor: $actor);
            MenuItemUpdated::dispatch($copy->tenant_id, $copy->id, 'created');

            return $copy;
        });
    }

    /** Permanently deletes an archived item (and its photos). */
    public function delete(MenuItem $item, User $actor): void
    {
        $mediaIds = DB::transaction(function () use ($item, $actor): array {
            $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== MenuItemStatus::Archived) {
                throw new MenuRuleViolation(__('Archive the item before deleting it.'), 'item');
            }
            // A free-item offer names it (Phase 08, ADR-0018); eligible-item links are removed with it.
            if (DB::table('campaign_rewards')->where('reward_item_id', $locked->id)->exists()) {
                throw new MenuRuleViolation(__('This item is the free item of an offer. Keep it archived instead of deleting it.'), 'item');
            }
            $mediaIds = MenuItemImage::query()->where('menu_item_id', $locked->id)->pluck('media_id')->all();
            $this->audit->record('menu.item_deleted', $locked, ['name' => $locked->name], actor: $actor);
            MenuItemImage::query()->where('menu_item_id', $locked->id)->delete();
            $locked->delete();
            MenuItemUpdated::dispatch($locked->tenant_id, $locked->id, 'deleted');

            return $mediaIds;
        });

        foreach (MediaAsset::query()->whereIn('id', $mediaIds ?: [0])->get() as $asset) {
            $this->media->delete($asset, $actor);
        }
    }

    /** Adds the item to a category (end of the list); nothing happens if it is already there. */
    public function place(MenuItem $item, MenuCategory $category, User $actor): void
    {
        DB::transaction(function () use ($item, $category, $actor): void {
            if (MenuItemCategory::query()->where('category_id', $category->id)->where('menu_item_id', $item->id)->exists()) {
                return;
            }
            $row = new MenuItemCategory;
            $row->forceFill(['menu_item_id' => $item->id, 'category_id' => $category->id, 'sort_order' => (int) MenuItemCategory::query()->where('category_id', $category->id)->max('sort_order') + 1])->save();
            $this->audit->record('menu.item_placed', $item, ['category' => $category->public_id], actor: $actor);
            MenuItemUpdated::dispatch($item->tenant_id, $item->id, 'placed');
        });
    }

    public function unplace(MenuItem $item, MenuCategory $category, User $actor): void
    {
        DB::transaction(function () use ($item, $category, $actor): void {
            if (MenuItemCategory::query()->where('category_id', $category->id)->where('menu_item_id', $item->id)->delete() > 0) {
                $this->audit->record('menu.item_unplaced', $item, ['category' => $category->public_id], actor: $actor);
                MenuItemUpdated::dispatch($item->tenant_id, $item->id, 'unplaced');
            }
        });
    }

    /**
     * New order of the items in one category.
     *
     * @param  list<string>  $itemPublicIds
     */
    public function reorderInCategory(MenuCategory $category, array $itemPublicIds, User $actor): void
    {
        DB::transaction(function () use ($category, $itemPublicIds, $actor): void {
            $ids = MenuItem::query()->whereIn('public_id', $itemPublicIds)->pluck('id', 'public_id');
            $links = MenuItemCategory::query()->where('category_id', $category->id)->lockForUpdate()->get()->keyBy('menu_item_id');
            $position = 0;
            foreach ($itemPublicIds as $publicId) {
                if (($id = $ids->get($publicId)) !== null && ($link = $links->pull($id)) !== null) {
                    $link->forceFill(['sort_order' => ++$position])->save();
                }
            }
            foreach ($links->sortBy('sort_order') as $link) {
                $link->forceFill(['sort_order' => ++$position])->save();
            }
            $this->audit->record('menu.items_reordered', $category, [], actor: $actor);
            MenuItemUpdated::dispatch($category->tenant_id, (int) ($ids->first() ?? 0), 'reordered');
        });
    }

    /** Moves an item one place up (-1) or down (+1) within a category. */
    public function moveInCategory(MenuItem $item, MenuCategory $category, int $direction, User $actor): void
    {
        $order = MenuItemCategory::query()->where('category_id', $category->id)->orderBy('sort_order')->orderBy('id')->pluck('menu_item_id')->all();
        $index = array_search($item->id, $order, true);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);
        if ($target === false || $target < 0 || $target >= count($order)) {
            return;
        }
        [$order[$index], $order[$target]] = [$order[$target], $order[$index]];
        $publicIds = MenuItem::query()->whereIn('id', $order)->pluck('public_id', 'id');

        $this->reorderInCategory($category, array_values(array_map(fn (int $id): string => (string) $publicIds->get($id), $order)), $actor);
    }

    public function addImage(MenuItem $item, UploadedFile $file, User $actor, ?string $altText = null): MenuItemImage
    {
        if (MenuItemImage::query()->where('menu_item_id', $item->id)->count() >= MenuItem::MAX_IMAGES) {
            throw new MenuRuleViolation(__('An item can have at most :max photos.', ['max' => MenuItem::MAX_IMAGES]), 'image');
        }

        $asset = $this->media->store($file, MediaPurpose::MenuItem, $actor, $altText ?? $item->name);

        try {
            return DB::transaction(function () use ($item, $asset, $actor): MenuItemImage {
                $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $count = MenuItemImage::query()->where('menu_item_id', $locked->id)->count();
                if ($count >= MenuItem::MAX_IMAGES) {
                    throw new MenuRuleViolation(__('An item can have at most :max photos.', ['max' => MenuItem::MAX_IMAGES]), 'image');
                }
                $image = new MenuItemImage;
                $image->forceFill(['menu_item_id' => $locked->id, 'media_id' => $asset->id, 'sort_order' => $count + 1, 'is_primary' => $count === 0])->save();
                $this->audit->record('menu.item_image_added', $locked, ['media' => $asset->public_id], actor: $actor);
                MenuItemUpdated::dispatch($locked->tenant_id, $locked->id, 'images');

                return $image;
            });
        } catch (\Throwable $e) {
            $this->media->delete($asset, $actor);

            throw $e;
        }
    }

    public function removeImage(MenuItem $item, MenuItemImage $image, User $actor): void
    {
        $mediaId = DB::transaction(function () use ($item, $image, $actor): int {
            $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $row = MenuItemImage::query()->whereKey($image->id)->where('menu_item_id', $locked->id)->firstOrFail();
            $row->delete();
            if ($row->is_primary && ($next = MenuItemImage::query()->where('menu_item_id', $locked->id)->orderBy('sort_order')->orderBy('id')->first()) !== null) {
                $next->forceFill(['is_primary' => true])->save();
            }
            $this->audit->record('menu.item_image_removed', $locked, [], actor: $actor);
            MenuItemUpdated::dispatch($locked->tenant_id, $locked->id, 'images');

            return $row->media_id;
        });

        if (($asset = MediaAsset::query()->find($mediaId)) !== null) {
            $this->media->delete($asset, $actor);
        }
    }

    public function makePrimaryImage(MenuItem $item, MenuItemImage $image, User $actor): void
    {
        DB::transaction(function () use ($item, $image, $actor): void {
            $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $row = MenuItemImage::query()->whereKey($image->id)->where('menu_item_id', $locked->id)->firstOrFail();
            MenuItemImage::query()->where('menu_item_id', $locked->id)->update(['is_primary' => false]);
            $row->forceFill(['is_primary' => true])->save();
            $this->audit->record('menu.item_image_primary', $locked, [], actor: $actor);
            MenuItemUpdated::dispatch($locked->tenant_id, $locked->id, 'images');
        });
    }

    /**
     * Categories, dietary tags, allergens and modifier groups. Lists that are absent from
     * $data are left unchanged; ids from another restaurant are refused.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncLinks(MenuItem $item, array $data): void
    {
        if (array_key_exists('categories', $data)) {
            $publicIds = array_values(array_unique(array_map('strval', (array) $data['categories'])));
            $categories = MenuCategory::query()->whereIn('public_id', $publicIds)->get();
            if ($categories->count() !== count($publicIds)) {
                throw new MenuRuleViolation(__('Choose categories of this restaurant\'s menus.'), 'categories');
            }
            MenuItemCategory::query()->where('menu_item_id', $item->id)->whereNotIn('category_id', $categories->modelKeys() ?: [0])->delete();
            $existing = MenuItemCategory::query()->where('menu_item_id', $item->id)->pluck('category_id')->all();
            foreach ($categories as $category) {
                if (! in_array($category->id, $existing, true)) {
                    $row = new MenuItemCategory;
                    $row->forceFill(['menu_item_id' => $item->id, 'category_id' => $category->id, 'sort_order' => (int) MenuItemCategory::query()->where('category_id', $category->id)->max('sort_order') + 1])->save();
                }
            }
        }

        $this->syncPivot($item, $data, 'dietary_tags', MenuItemDietaryTag::class, 'dietary_tag_id',
            fn (array $ids) => DietaryTag::query()->whereIn('id', array_map('intval', $ids))->pluck('id')->all());
        $this->syncPivot($item, $data, 'allergens', MenuItemAllergen::class, 'allergen_id',
            fn (array $codes) => Allergen::query()->whereIn('code', $codes)->pluck('id')->all());
        $this->syncPivot($item, $data, 'modifier_groups', MenuItemModifierGroup::class, 'modifier_group_id',
            fn (array $publicIds) => ModifierGroup::query()->whereIn('public_id', $publicIds)->pluck('id')->all());
    }

    /**
     * @param  class-string<Model>  $pivot
     * @param  \Closure(list<string>): list<int>  $resolve
     */
    private function syncPivot(MenuItem $item, array $data, string $key, string $pivot, string $column, \Closure $resolve): void
    {
        if (! array_key_exists($key, $data)) {
            return;
        }
        $wanted = array_values(array_unique(array_filter(array_map('strval', (array) $data[$key]), fn (string $v): bool => $v !== '')));
        $ids = $resolve($wanted);
        if (count($ids) !== count($wanted)) {
            throw new MenuRuleViolation(__('Choose from the list.'), $key);
        }

        $pivot::query()->where('menu_item_id', $item->id)->whereNotIn($column, $ids ?: [0])->delete();
        $existing = $pivot::query()->where('menu_item_id', $item->id)->pluck($column)->all();
        foreach (array_values(array_diff($ids, $existing)) as $position => $id) {
            $row = new $pivot;
            $row->forceFill(['menu_item_id' => $item->id, $column => $id] + ($pivot === MenuItemModifierGroup::class ? ['sort_order' => count($existing) + $position + 1] : []))->save();
        }
    }

    /** @param  list<array{public_id: ?string, name: string, translations: ?array<string, string>, price: string, status: OptionStatus}>  $variants */
    private function syncVariants(MenuItem $item, array $variants): void
    {
        $existing = MenuItemVariant::query()->where('menu_item_id', $item->id)->get()->keyBy('public_id');
        $keep = [];
        foreach ($variants as $position => $v) {
            $variant = ($v['public_id'] !== null ? $existing->get($v['public_id']) : null) ?? new MenuItemVariant;
            $variant->forceFill([
                'menu_item_id' => $item->id,
                'name' => $v['name'],
                'translations' => $v['translations'],
                'price' => $v['price'],
                'status' => $v['status'],
                'sort_order' => $position + 1,
            ])->save();
            $keep[] = $variant->id;
        }
        MenuItemVariant::query()->where('menu_item_id', $item->id)->whereNotIn('id', $keep ?: [0])->delete();
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $input
     * @return list<array{public_id: ?string, name: string, translations: ?array<string, string>, price: string, status: OptionStatus}>
     */
    private function variants(array $input): array
    {
        $tenant = $this->context->tenantOrFail('read item sizes');
        $variants = [];
        foreach (array_values($input) as $i => $v) {
            if (trim((string) ($v['name'] ?? '')) === '' && trim((string) ($v['price'] ?? '')) === '') {
                continue;
            }
            $variants[] = [
                'public_id' => ($id = trim((string) ($v['public_id'] ?? ''))) === '' ? null : $id,
                'name' => MenuInput::name($v['name'] ?? '', "variants.$i.name", 80),
                'translations' => MenuInput::nameTranslations((array) ($v['translations'] ?? []), $tenant->locale, "variants.$i.translations", 80),
                'price' => MenuInput::price($v['price'] ?? '', "variants.$i.price"),
                'status' => OptionStatus::tryFrom((string) ($v['status'] ?? 'active')) ?? OptionStatus::Active,
            ];
        }

        if (count($variants) > (int) config('menu.max_variants_per_item', 10)) {
            throw new MenuRuleViolation(__('At most :max sizes per item.', ['max' => config('menu.max_variants_per_item', 10)]), 'variants');
        }
        $names = array_map(fn (array $v): string => mb_strtolower($v['name']), $variants);
        if (count($names) !== count(array_unique($names))) {
            throw new MenuRuleViolation(__('Each size needs a different name.'), 'variants');
        }

        return $variants;
    }

    /** @return array{fields: array<string, mixed>, translations: array<string, array{name: string, description: ?string}>} */
    private function attributes(array $data): array
    {
        $tenant = $this->context->tenantOrFail('save menu item');
        $minutes = trim((string) ($data['preparation_minutes'] ?? ''));
        if ($minutes !== '' && (! ctype_digit($minutes) || (int) $minutes < 1 || (int) $minutes > (int) config('menu.max_preparation_minutes', 240))) {
            throw new MenuRuleViolation(__('Enter a preparation time between 1 and :max minutes.', ['max' => config('menu.max_preparation_minutes', 240)]), 'preparation_minutes');
        }

        return [
            'fields' => [
                'name' => MenuInput::name($data['name'] ?? '', 'name', 150),
                'description' => MenuInput::description($data['description'] ?? null, 'description'),
                'base_price' => MenuInput::price($data['base_price'] ?? '', 'base_price'),
                'preparation_minutes' => $minutes === '' ? null : (int) $minutes,
                'is_featured' => filter_var($data['is_featured'] ?? false, FILTER_VALIDATE_BOOL),
            ],
            'translations' => MenuInput::translations($data['translations'] ?? null, $tenant->locale, 150),
        ];
    }

    /** @param  list<MenuItemStatus>  $allowed */
    private function status(mixed $value, array $allowed): MenuItemStatus
    {
        $status = $value instanceof MenuItemStatus ? $value : MenuItemStatus::tryFrom((string) $value);
        if ($status === null || ! in_array($status, $allowed, true)) {
            throw new MenuRuleViolation(__('Choose a status from the list.'), 'status');
        }

        return $status;
    }

    private function slug(string $name): string
    {
        return MenuInput::uniqueSlug($name, 160, fn (string $s): bool => MenuItem::query()->where('slug', $s)->exists(), 'item');
    }
}
