<?php

namespace App\Livewire\Tenant\Menu;

use App\Enums\Menu\CategoryStatus;
use App\Livewire\Concerns\TenantAware;
use App\Livewire\Tenant\Menu\Concerns\UsesMenu;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Services\Menu\MenuCategoryService;
use App\Support\Locales;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * SRS §10.3 CategorySorter: add, edit, delete and order a menu's categories and
 * subcategories (two levels, no cycles — enforced by MenuCategoryService). Order changes come
 * from up/down buttons or native drag-and-drop (Alpine), both calling reorder().
 */
class CategorySorter extends Component
{
    use TenantAware, UsesMenu;

    public ?string $editing = null;

    public string $name = '';

    public string $description = '';

    public string $parent = '';

    public string $status = 'active';

    /** @var array<string, array{name: ?string, description: ?string}> */
    public array $translations = [];

    public bool $showForm = false;

    public function mount(Menu $menu): void
    {
        Gate::authorize('view', $menu);
        $this->menuPublicId = $menu->public_id;
        $this->resetForm();
    }

    public function create(?string $parent = null): void
    {
        Gate::authorize('update', $this->menu());
        $this->resetForm();
        $this->parent = (string) $parent;
        $this->showForm = true;
    }

    public function edit(string $publicId): void
    {
        $menu = $this->menu();
        Gate::authorize('update', $menu);
        $category = MenuCategory::query()->where('menu_id', $menu->id)->where('public_id', $publicId)->with(['translations', 'parent'])->firstOrFail();
        $this->resetForm();
        $this->editing = $category->public_id;
        $this->name = $category->name;
        $this->description = (string) $category->description;
        $this->parent = (string) $category->parent?->public_id;
        $this->status = $category->status->value;
        foreach ($category->translations as $t) {
            if (isset($this->translations[$t->locale])) {
                $this->translations[$t->locale] = ['name' => $t->name, 'description' => $t->description];
            }
        }
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(MenuCategoryService $categories): void
    {
        $menu = $this->menu();
        Gate::authorize('update', $menu);
        $max = (int) config('menu.max_description_length', 1000);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:'.$max],
            'parent' => ['nullable', 'string', 'max:26'],
            'status' => ['required', Rule::enum(CategoryStatus::class)],
            'translations' => ['array'],
            'translations.*.name' => ['nullable', 'string', 'max:120'],
            'translations.*.description' => ['nullable', 'string', 'max:'.$max],
        ]);

        $saved = $this->attempt(function () use ($categories, $menu, $data): void {
            if ($this->editing !== null) {
                $category = MenuCategory::query()->where('menu_id', $menu->id)->where('public_id', $this->editing)->firstOrFail();
                $categories->update($category, $data, auth()->user());
            } else {
                $categories->create($menu, $data, auth()->user());
            }
        });

        if ($saved) {
            session()->flash('status', __('Category saved.'));
            $this->resetForm();
            $this->dispatch('categories-updated');
        }
    }

    public function delete(string $publicId, MenuCategoryService $categories): void
    {
        $menu = $this->menu();
        Gate::authorize('update', $menu);
        $category = MenuCategory::query()->where('menu_id', $menu->id)->where('public_id', $publicId)->firstOrFail();
        if ($this->attempt(fn () => $categories->delete($category, auth()->user()), 'categories')) {
            session()->flash('status', __('Category deleted. Its items are still in your item library.'));
            $this->dispatch('categories-updated');
        }
    }

    public function move(string $publicId, string $direction, MenuCategoryService $categories): void
    {
        $menu = $this->menu();
        Gate::authorize('update', $menu);
        $category = MenuCategory::query()->where('menu_id', $menu->id)->where('public_id', $publicId)->firstOrFail();
        $categories->move($category, $direction === 'up' ? -1 : 1, auth()->user());
        $this->dispatch('categories-updated');
    }

    /** @param  list<string>  $publicIds */
    public function reorder(?string $parent, array $publicIds, MenuCategoryService $categories): void
    {
        $menu = $this->menu();
        Gate::authorize('update', $menu);
        $publicIds = array_slice(array_values(array_filter($publicIds, 'is_string')), 0, 500);
        $this->attempt(fn () => $categories->reorder($menu, $parent ?: null, $publicIds, auth()->user()), 'categories');
        $this->dispatch('categories-updated');
    }

    public function render(MenuCategoryService $categories): View
    {
        $menu = $this->menu();
        $tree = $categories->tree($menu);
        $counts = MenuCategory::query()->where('menu_id', $menu->id)->withCount('items')->pluck('items_count', 'id');

        return view('livewire.tenant.menu.category-sorter', [
            'tenant' => $this->tenant(),
            'menu' => $menu,
            'tree' => $tree,
            'counts' => $counts,
            'parents' => collect($tree)->where('depth', 0)->pluck('category')
                ->reject(fn (MenuCategory $c): bool => $c->public_id === $this->editing),
            'statuses' => CategoryStatus::cases(),
            'otherLocales' => $this->otherLocales(),
            'canUpdate' => Gate::allows('update', $menu),
        ]);
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editing = null;
        $this->name = '';
        $this->description = '';
        $this->parent = '';
        $this->status = CategoryStatus::Active->value;
        $this->translations = array_map(fn (): array => ['name' => null, 'description' => null], $this->otherLocales());
        $this->showForm = false;
    }

    /** @return array<string, string> */
    private function otherLocales(): array
    {
        return array_diff_key(Locales::supported(), [$this->tenant()->locale => true]);
    }
}
