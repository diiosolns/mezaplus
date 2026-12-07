<?php

namespace App\Services\Menu;

use App\Enums\Menu\CategoryStatus;
use App\Enums\Restaurant\MediaPurpose;
use App\Events\Menu\MenuUpdated;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Media\MediaAsset;
use App\Models\Menu\CategoryTranslation;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Media\MediaService;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * SRS §04 categories and subcategories (ADR-0016). Two levels; a parent must be a top-level
 * category of the same menu (the composite FK also refuses another menu or restaurant), a
 * category can never become its own ancestor, and a category with subcategories cannot be
 * moved under another. Structure changes lock the menu row, so concurrent moves cannot
 * build a cycle.
 */
class MenuCategoryService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly MediaService $media,
    ) {}

    /** @param  array{name: string, description?: ?string, parent?: ?string, status?: ?string, translations?: array<string, array<string, ?string>>}  $data */
    public function create(Menu $menu, array $data, User $actor): MenuCategory
    {
        $attributes = $this->attributes($data);

        try {
            return DB::transaction(function () use ($menu, $data, $attributes, $actor): MenuCategory {
                $lockedMenu = Menu::query()->whereKey($menu->id)->lockForUpdate()->firstOrFail();
                $parent = $this->parent($lockedMenu, $data['parent'] ?? null);

                $category = new MenuCategory;
                $category->forceFill($attributes['fields'] + [
                    'menu_id' => $lockedMenu->id,
                    'parent_id' => $parent?->id,
                    'slug' => MenuInput::uniqueSlug($attributes['fields']['name'], 80, fn (string $s): bool => MenuCategory::query()->where('menu_id', $lockedMenu->id)->where('slug', $s)->exists(), 'category'),
                    'sort_order' => (int) MenuCategory::query()->where('menu_id', $lockedMenu->id)->where('parent_id', $parent?->id)->max('sort_order') + 1,
                ])->save();
                MenuInput::syncTranslations(CategoryTranslation::class, 'category_id', $category->id, $attributes['translations']);

                $this->audit->record('menu.category_created', $category, ['menu' => $lockedMenu->public_id, 'parent' => $parent?->public_id], actor: $actor);
                MenuUpdated::dispatch($lockedMenu->tenant_id, $lockedMenu->id, 'category_created');

                return $category;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MenuRuleViolation(__('Another category in this menu has a very similar name.'), 'name');
        }
    }

    /** @param  array{name: string, description?: ?string, parent?: ?string, status?: ?string, translations?: array<string, array<string, ?string>>}  $data */
    public function update(MenuCategory $category, array $data, User $actor): MenuCategory
    {
        $attributes = $this->attributes($data);

        return DB::transaction(function () use ($category, $data, $attributes, $actor): MenuCategory {
            $menu = Menu::query()->whereKey($category->menu_id)->lockForUpdate()->firstOrFail();
            $locked = MenuCategory::query()->whereKey($category->id)->firstOrFail();
            $parent = $this->parent($menu, $data['parent'] ?? null);
            $this->assertCanMoveUnder($locked, $parent);

            $locked->forceFill($attributes['fields'] + ['parent_id' => $parent?->id]);
            if ($locked->isDirty('parent_id')) {
                $locked->sort_order = (int) MenuCategory::query()->where('menu_id', $menu->id)->where('parent_id', $parent?->id)->max('sort_order') + 1;
            }
            $changes = array_keys($locked->getDirty());
            $locked->save();
            MenuInput::syncTranslations(CategoryTranslation::class, 'category_id', $locked->id, $attributes['translations']);

            $this->audit->record('menu.category_updated', $locked, ['changed' => $changes], actor: $actor);
            MenuUpdated::dispatch($menu->tenant_id, $menu->id, 'category_updated');

            return $locked;
        });
    }

    /**
     * New order of the categories under one parent (null = top level).
     *
     * @param  list<string>  $publicIds
     */
    public function reorder(Menu $menu, ?string $parentPublicId, array $publicIds, User $actor): void
    {
        DB::transaction(function () use ($menu, $parentPublicId, $publicIds, $actor): void {
            $lockedMenu = Menu::query()->whereKey($menu->id)->lockForUpdate()->firstOrFail();
            $parent = $this->parent($lockedMenu, $parentPublicId);
            $siblings = MenuCategory::query()->where('menu_id', $lockedMenu->id)->where('parent_id', $parent?->id)->get()->keyBy('public_id');

            $position = 0;
            foreach (array_unique($publicIds) as $publicId) {
                if (($category = $siblings->pull($publicId)) !== null) {
                    $category->forceFill(['sort_order' => ++$position])->save();
                }
            }
            foreach ($siblings->sortBy('sort_order') as $rest) {
                $rest->forceFill(['sort_order' => ++$position])->save();
            }

            $this->audit->record('menu.categories_reordered', $lockedMenu, ['parent' => $parent?->public_id], actor: $actor);
            MenuUpdated::dispatch($lockedMenu->tenant_id, $lockedMenu->id, 'categories_reordered');
        });
    }

    /** Moves a category one place up (-1) or down (+1) among its siblings. */
    public function move(MenuCategory $category, int $direction, User $actor): void
    {
        $siblings = MenuCategory::query()->where('menu_id', $category->menu_id)->where('parent_id', $category->parent_id)
            ->orderBy('sort_order')->orderBy('id')->pluck('public_id')->all();
        $index = array_search($category->public_id, $siblings, true);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);
        if ($target === false || $target < 0 || $target >= count($siblings)) {
            return;
        }
        [$siblings[$index], $siblings[$target]] = [$siblings[$target], $siblings[$index]];
        $parent = $category->parent_id !== null ? MenuCategory::query()->whereKey($category->parent_id)->value('public_id') : null;

        $this->reorder(Menu::query()->findOrFail($category->menu_id), $parent, $siblings, $actor);
    }

    /** Deletes a category without subcategories; its items stay in the item library. */
    public function delete(MenuCategory $category, User $actor): void
    {
        $imageId = DB::transaction(function () use ($category, $actor): ?int {
            $menu = Menu::query()->whereKey($category->menu_id)->lockForUpdate()->firstOrFail();
            $locked = MenuCategory::query()->whereKey($category->id)->firstOrFail();
            if (MenuCategory::query()->where('parent_id', $locked->id)->exists()) {
                throw new MenuRuleViolation(__('Delete or move its subcategories first.'), 'category');
            }

            $this->audit->record('menu.category_deleted', $locked, ['name' => $locked->name], actor: $actor);
            $locked->delete();
            MenuUpdated::dispatch($menu->tenant_id, $menu->id, 'category_deleted');

            return $locked->image_id;
        });

        if ($imageId !== null && ($asset = MediaAsset::query()->find($imageId)) !== null) {
            $this->media->delete($asset, $actor);
        }
    }

    public function replaceImage(MenuCategory $category, UploadedFile $file, User $actor): MediaAsset
    {
        $asset = $this->media->store($file, MediaPurpose::Category, $actor, $category->name);

        try {
            $previous = DB::transaction(function () use ($category, $asset, $actor): ?int {
                $locked = MenuCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
                $previous = $locked->image_id;
                $locked->forceFill(['image_id' => $asset->id])->save();
                $this->audit->record('menu.category_image_changed', $locked, ['media' => $asset->public_id], actor: $actor);
                MenuUpdated::dispatch($locked->tenant_id, $locked->menu_id, 'category_image');

                return $previous;
            });
        } catch (\Throwable $e) {
            $this->media->delete($asset, $actor);

            throw $e;
        }

        if ($previous !== null && ($old = MediaAsset::query()->find($previous)) !== null) {
            $this->media->delete($old, $actor);
        }

        return $asset;
    }

    public function removeImage(MenuCategory $category, User $actor): void
    {
        $previous = DB::transaction(function () use ($category, $actor): ?int {
            $locked = MenuCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->image_id;
            if ($previous !== null) {
                $locked->forceFill(['image_id' => null])->save();
                $this->audit->record('menu.category_image_removed', $locked, [], actor: $actor);
                MenuUpdated::dispatch($locked->tenant_id, $locked->menu_id, 'category_image');
            }

            return $previous;
        });

        if ($previous !== null && ($old = MediaAsset::query()->find($previous)) !== null) {
            $this->media->delete($old, $actor);
        }
    }

    /**
     * Top-level categories first, each followed by its subcategories.
     *
     * @return list<array{category: MenuCategory, depth: int}>
     */
    public function tree(Menu $menu): array
    {
        $all = MenuCategory::query()->where('menu_id', $menu->id)->with('translations')->orderBy('sort_order')->orderBy('id')->get();
        $rows = [];
        foreach ($all->whereNull('parent_id') as $top) {
            $rows[] = ['category' => $top, 'depth' => 0];
            foreach ($all->where('parent_id', $top->id) as $child) {
                $rows[] = ['category' => $child, 'depth' => 1];
            }
        }

        return $rows;
    }

    private function parent(Menu $menu, ?string $publicId): ?MenuCategory
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $parent = MenuCategory::query()->where('menu_id', $menu->id)->where('public_id', $publicId)->first()
            ?? throw new MenuRuleViolation(__('Choose a parent category from this menu.'), 'parent');

        if ($parent->parent_id !== null) {
            throw new MenuRuleViolation(__('Subcategories cannot have their own subcategories.'), 'parent');
        }

        return $parent;
    }

    /** No cycles (a category under itself or its own subcategory) and at most two levels. */
    private function assertCanMoveUnder(MenuCategory $category, ?MenuCategory $parent): void
    {
        if ($parent === null) {
            return;
        }

        $ancestorId = $parent->id;
        $guard = 0;
        while ($ancestorId !== null && $guard++ < 10) {
            if ($ancestorId === $category->id) {
                throw new MenuRuleViolation(__('A category cannot be placed inside itself or its own subcategory.'), 'parent');
            }
            $ancestorId = MenuCategory::query()->whereKey($ancestorId)->value('parent_id');
        }

        if (MenuCategory::query()->where('parent_id', $category->id)->exists()) {
            throw new MenuRuleViolation(__('A category with subcategories cannot become a subcategory.'), 'parent');
        }
    }

    /** @return array{fields: array<string, mixed>, translations: array<string, array{name: string, description: ?string}>} */
    private function attributes(array $data): array
    {
        $tenant = $this->context->tenantOrFail('change menu categories');
        $status = CategoryStatus::tryFrom((string) ($data['status'] ?? CategoryStatus::Active->value))
            ?? throw new MenuRuleViolation(__('Choose a status from the list.'), 'status');

        return [
            'fields' => [
                'name' => MenuInput::name($data['name'] ?? '', 'name', 120),
                'description' => MenuInput::description($data['description'] ?? null, 'description'),
                'status' => $status,
            ],
            'translations' => MenuInput::translations($data['translations'] ?? null, $tenant->locale, 120),
        ];
    }
}
