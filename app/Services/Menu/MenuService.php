<?php

namespace App\Services\Menu;

use App\DTOs\Menu\MenuPublishCheck;
use App\Enums\Menu\CategoryStatus;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Tenancy\MenuStatus;
use App\Events\Menu\MenuPublished;
use App\Events\Menu\MenuUpdated;
use App\Exceptions\Menu\MenuNotPublishable;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Media\MediaAsset;
use App\Models\Menu\CategoryTranslation;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuBranch;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemTranslation;
use App\Models\Menu\MenuSchedule;
use App\Models\Menu\MenuTranslation;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Media\MediaService;
use App\Services\Restaurant\PublishReadinessService;
use App\Support\Locales;
use App\Support\TenantContext;
use App\Support\Time\WeeklySchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 MenuService: menu CRUD, translations, branch assignment, schedules and the
 * draft → published → archived lifecycle (ADR-0016). Works on the tenant in context; callers
 * authorize (MenuPolicy). Every change dispatches MenuPublished or MenuUpdated after commit,
 * which clears the restaurant's menu cache.
 */
class MenuService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly MediaService $media,
        private readonly PublishReadinessService $readiness,
    ) {}

    /** @param  array{name?: ?string, description?: ?string, translations?: array<string, array<string, ?string>>}  $data */
    public function create(array $data, User $actor): Menu
    {
        $tenant = $this->context->tenantOrFail('create menu');
        $name = MenuInput::name($data['name'] ?? '', 'name', 120);
        $description = MenuInput::description($data['description'] ?? null, 'description');
        $translations = MenuInput::translations($data['translations'] ?? null, $tenant->locale, 120);

        try {
            return DB::transaction(function () use ($tenant, $name, $description, $translations, $actor): Menu {
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $menu = new Menu;
                $menu->forceFill([
                    'name' => $name,
                    'slug' => MenuInput::uniqueSlug($name, 60, fn (string $s): bool => Menu::query()->where('slug', $s)->exists(), 'menu'),
                    'description' => $description,
                    'status' => MenuStatus::Draft,
                    'sort_order' => (int) Menu::query()->max('sort_order') + 1,
                ])->save();
                MenuInput::syncTranslations(MenuTranslation::class, 'menu_id', $menu->id, $translations);

                $this->audit->record('menu.created', $menu, ['name' => $name], actor: $actor);
                MenuUpdated::dispatch($menu->tenant_id, $menu->id, 'created');

                return $menu;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MenuRuleViolation(__('Another menu has a very similar name. Try a different name.'), 'name');
        }
    }

    /** @param  array{name?: ?string, description?: ?string, translations?: array<string, array<string, ?string>>}  $data */
    public function update(Menu $menu, array $data, User $actor): Menu
    {
        $tenant = $this->context->tenantOrFail('update menu');
        $name = MenuInput::name($data['name'] ?? '', 'name', 120);
        $description = MenuInput::description($data['description'] ?? null, 'description');
        $translations = MenuInput::translations($data['translations'] ?? null, $tenant->locale, 120);

        return DB::transaction(function () use ($menu, $name, $description, $translations, $actor): Menu {
            $locked = $this->lock($menu);
            $locked->forceFill(['name' => $name, 'description' => $description]);
            $changes = array_keys($locked->getDirty());
            $locked->save();
            MenuInput::syncTranslations(MenuTranslation::class, 'menu_id', $locked->id, $translations);

            $this->audit->record('menu.updated', $locked, ['changed' => $changes], actor: $actor);
            MenuUpdated::dispatch($locked->tenant_id, $locked->id, 'updated');

            return $locked;
        });
    }

    /**
     * Branches the menu is offered at; an empty list means every branch.
     *
     * @param  list<string>  $branchPublicIds
     */
    public function setBranches(Menu $menu, array $branchPublicIds, User $actor): void
    {
        $branchPublicIds = array_values(array_unique(array_map('strval', $branchPublicIds)));
        $branches = Branch::query()->whereIn('public_id', $branchPublicIds)->get();
        if ($branches->count() !== count($branchPublicIds)) {
            throw new MenuRuleViolation(__('Choose branches of this restaurant.'), 'branches');
        }

        DB::transaction(function () use ($menu, $branches, $actor): void {
            $locked = $this->lock($menu);
            MenuBranch::query()->where('menu_id', $locked->id)->whereNotIn('branch_id', $branches->modelKeys() ?: [0])->delete();
            $existing = MenuBranch::query()->where('menu_id', $locked->id)->pluck('branch_id')->all();
            foreach ($branches as $branch) {
                if (! in_array($branch->id, $existing, true)) {
                    $row = new MenuBranch;
                    $row->forceFill(['menu_id' => $locked->id, 'branch_id' => $branch->id])->save();
                }
            }

            $this->audit->record('menu.branches_updated', $locked, ['branches' => $branches->pluck('public_id')->all()], actor: $actor);
            MenuUpdated::dispatch($locked->tenant_id, $locked->id, 'branches');
        });
    }

    /**
     * Replaces the weekly schedule. An empty week means the menu is always available.
     *
     * @param  array<int|string, list<array{starts?: ?string, ends?: ?string}>>  $week
     */
    public function saveSchedule(Menu $menu, array $week, User $actor): void
    {
        $periods = WeeklySchedule::normalise($week, (int) config('menu.max_schedule_periods', 3));

        DB::transaction(function () use ($menu, $periods, $actor): void {
            $locked = $this->lock($menu);
            MenuSchedule::query()->where('menu_id', $locked->id)->delete();
            foreach ($periods as $p) {
                $row = new MenuSchedule;
                $row->forceFill(['menu_id' => $locked->id, 'day_of_week' => $p['day'], 'starts_at' => $p['starts'], 'ends_at' => $p['ends']])->save();
            }

            $this->audit->record('menu.schedule_updated', $locked, ['periods' => count($periods)], actor: $actor);
            MenuUpdated::dispatch($locked->tenant_id, $locked->id, 'schedule');
        });
    }

    /** @return array<int, list<array{starts: string, ends: string}>> ISO day => windows */
    public function scheduleWeek(Menu $menu): array
    {
        $week = array_fill_keys(range(1, 7), []);
        foreach (MenuSchedule::query()->where('menu_id', $menu->id)->orderBy('day_of_week')->orderBy('starts_at')->get() as $row) {
            $week[$row->day_of_week][] = ['starts' => substr((string) $row->starts_at, 0, 5), 'ends' => substr((string) $row->ends_at, 0, 5)];
        }

        return $week;
    }

    /** What must change before the menu can be published, and which translations are missing. */
    public function publishCheck(Menu $menu): MenuPublishCheck
    {
        $tenant = $this->context->tenantOrFail('check menu');
        $problems = [];

        if ($menu->status === MenuStatus::Archived) {
            $problems[] = __('Restore the menu from the archive first.');
        }

        foreach ($this->readiness->check()->missing() as $item) {
            if ($item->key !== 'menu_items') {
                $problems[] = $item->label;
            }
        }

        $categoryIds = $this->visibleCategoryIds($menu);
        $itemIds = $this->visibleItemIds($categoryIds);
        if ($itemIds === []) {
            $problems[] = __('Add at least one visible category with at least one active item.');
        }

        $warnings = [];
        foreach (array_diff(Locales::codes(), [$tenant->locale]) as $locale) {
            $language = Locales::supported()[$locale];
            $missing = 0;
            if (! MenuTranslation::query()->where('menu_id', $menu->id)->where('locale', $locale)->exists()) {
                $missing++;
            }
            $missing += count($categoryIds) - CategoryTranslation::query()->whereIn('category_id', $categoryIds ?: [0])->where('locale', $locale)->count();
            $missing += count($itemIds) - MenuItemTranslation::query()->whereIn('menu_item_id', $itemIds ?: [0])->where('locale', $locale)->count();
            if ($missing > 0) {
                $warnings[] = trans_choice(':count name is not translated into :language yet; customers will see the original.|:count names are not translated into :language yet; customers will see the original.', $missing, ['language' => $language]);
            }
        }

        return new MenuPublishCheck($problems, $warnings, count($itemIds));
    }

    public function publish(Menu $menu, User $actor): Menu
    {
        return DB::transaction(function () use ($menu, $actor): Menu {
            $locked = $this->lock($menu);
            $check = $this->publishCheck($locked);
            if (! $check->publishable()) {
                throw new MenuNotPublishable($check->problems);
            }

            $locked->forceFill(['status' => MenuStatus::Published, 'published_at' => now(), 'archived_at' => null])->save();
            $this->audit->record('menu.published', $locked, ['items' => $check->visibleItems], actor: $actor);
            MenuPublished::dispatch($locked->tenant_id, $locked->id, 'published');

            return $locked;
        });
    }

    public function unpublish(Menu $menu, User $actor): Menu
    {
        return $this->transition($menu, [MenuStatus::Published], MenuStatus::Draft, 'menu.unpublished', $actor);
    }

    public function archive(Menu $menu, User $actor): Menu
    {
        return $this->transition($menu, [MenuStatus::Draft, MenuStatus::Published], MenuStatus::Archived, 'menu.archived', $actor);
    }

    public function restore(Menu $menu, User $actor): Menu
    {
        return $this->transition($menu, [MenuStatus::Archived], MenuStatus::Draft, 'menu.restored', $actor);
    }

    /**
     * Deletes a draft or archived menu with its categories (items stay in the library).
     * The restaurant's last menu cannot be deleted.
     */
    public function delete(Menu $menu, User $actor): void
    {
        $images = DB::transaction(function () use ($menu, $actor): array {
            Tenant::query()->whereKey($menu->tenant_id)->lockForUpdate()->firstOrFail();
            $locked = $this->lock($menu);
            if ($locked->status === MenuStatus::Published) {
                throw new MenuRuleViolation(__('Unpublish or archive the menu before deleting it.'), 'menu');
            }
            if (Menu::query()->count() <= 1) {
                throw new MenuRuleViolation(__('A restaurant needs at least one menu.'), 'menu');
            }

            $images = MenuCategory::query()->where('menu_id', $locked->id)->whereNotNull('image_id')->pluck('image_id')->all();
            $this->audit->record('menu.deleted', $locked, ['name' => $locked->name], actor: $actor);
            // Subcategories first, then top-level categories, then the menu (FK cascades cover the rest).
            MenuCategory::query()->where('menu_id', $locked->id)->whereNotNull('parent_id')->delete();
            MenuCategory::query()->where('menu_id', $locked->id)->delete();
            $locked->delete();
            MenuUpdated::dispatch($locked->tenant_id, $locked->id, 'deleted');

            return $images;
        });

        foreach (MediaAsset::query()->whereIn('id', $images ?: [0])->get() as $asset) {
            $this->media->delete($asset, $actor);
        }
    }

    /** @param  list<string>  $publicIds  menus in the new order */
    public function reorder(array $publicIds, User $actor): void
    {
        DB::transaction(function () use ($publicIds, $actor): void {
            $menus = Menu::query()->whereIn('public_id', $publicIds)->lockForUpdate()->get()->keyBy('public_id');
            $position = 0;
            foreach ($publicIds as $publicId) {
                if (($menu = $menus->get($publicId)) !== null) {
                    $menu->forceFill(['sort_order' => ++$position])->save();
                }
            }
            $this->audit->record('menu.reordered', null, ['count' => $position], actor: $actor);
            if (($first = $menus->first()) !== null) {
                MenuUpdated::dispatch($first->tenant_id, $first->id, 'reordered');
            }
        });
    }

    /**
     * Ids of the menu's visible categories: active, and (for subcategories) with an active parent.
     *
     * @return list<int>
     */
    public function visibleCategoryIds(Menu $menu): array
    {
        $categories = MenuCategory::query()->where('menu_id', $menu->id)->get(['id', 'parent_id', 'status'])->keyBy('id');

        return $categories->filter(function (MenuCategory $c) use ($categories): bool {
            if ($c->status !== CategoryStatus::Active) {
                return false;
            }
            $parent = $c->parent_id !== null ? $categories->get($c->parent_id) : null;

            return $c->parent_id === null || ($parent !== null && $parent->status === CategoryStatus::Active);
        })->keys()->map(fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * Active items placed in the given categories.
     *
     * @param  list<int>  $categoryIds
     * @return list<int>
     */
    public function visibleItemIds(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        return MenuItem::query()->where('status', MenuItemStatus::Active->value)
            ->whereIn('id', DB::table('menu_item_categories')->whereIn('category_id', $categoryIds)->select('menu_item_id'))
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @return Collection<int, Menu> */
    public function all(): Collection
    {
        $this->context->tenantOrFail('list menus');

        return Menu::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @param  list<MenuStatus>  $from */
    private function transition(Menu $menu, array $from, MenuStatus $to, string $action, User $actor): Menu
    {
        return DB::transaction(function () use ($menu, $from, $to, $action, $actor): Menu {
            $locked = $this->lock($menu);
            if (! in_array($locked->status, $from, true)) {
                throw new MenuRuleViolation(__('The menu is :status.', ['status' => mb_strtolower($locked->status->label())]), 'menu');
            }

            $locked->forceFill([
                'status' => $to,
                'archived_at' => $to === MenuStatus::Archived ? now() : null,
            ])->save();
            $this->audit->record($action, $locked, ['to' => $to->value], actor: $actor);
            MenuUpdated::dispatch($locked->tenant_id, $locked->id, $to->value);

            return $locked;
        });
    }

    private function lock(Menu $menu): Menu
    {
        return Menu::query()->whereKey($menu->id)->lockForUpdate()->firstOrFail();
    }
}
