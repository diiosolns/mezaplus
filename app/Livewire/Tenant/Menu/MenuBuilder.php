<?php

namespace App\Livewire\Tenant\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Livewire\Concerns\TenantAware;
use App\Livewire\Tenant\Menu\Concerns\UsesMenu;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemCategory;
use App\Services\Menu\MenuItemService;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * SRS §10.3 MenuBuilder: puts items from the restaurant's item library into a menu's
 * categories and orders them (up/down or drag-and-drop). The same item can sit in several
 * categories and menus (ADR-0016); removing it here never deletes the item.
 */
class MenuBuilder extends Component
{
    use TenantAware, UsesMenu;

    public string $category = '';

    public string $search = '';

    public function mount(Menu $menu): void
    {
        Gate::authorize('view', $menu);
        $this->menuPublicId = $menu->public_id;
        $this->category = (string) MenuCategory::query()->where('menu_id', $menu->id)->orderByRaw('parent_id IS NOT NULL')->orderBy('sort_order')->value('public_id');
    }

    #[On('categories-updated')]
    public function refreshCategories(): void
    {
        if ($this->category !== '' && $this->selected() === null) {
            $this->category = '';
        }
    }

    public function select(string $publicId): void
    {
        $this->category = $publicId;
        $this->search = '';
        $this->resetValidation();
    }

    public function add(string $itemPublicId, MenuItemService $items): void
    {
        [$category, $item] = $this->authorized($itemPublicId);
        abort_if($item->status === MenuItemStatus::Archived, 404);
        $items->place($item, $category, auth()->user());
        $this->search = '';
    }

    public function remove(string $itemPublicId, MenuItemService $items): void
    {
        [$category, $item] = $this->authorized($itemPublicId);
        $items->unplace($item, $category, auth()->user());
    }

    public function move(string $itemPublicId, string $direction, MenuItemService $items): void
    {
        [$category, $item] = $this->authorized($itemPublicId);
        $items->moveInCategory($item, $category, $direction === 'up' ? -1 : 1, auth()->user());
    }

    /** @param  list<string>  $publicIds */
    public function reorder(array $publicIds, MenuItemService $items): void
    {
        Gate::authorize('update', $this->menu());
        $category = $this->selected() ?? abort(404);
        $items->reorderInCategory($category, array_slice(array_values(array_filter($publicIds, 'is_string')), 0, 1000), auth()->user());
    }

    public function render(): View
    {
        $menu = $this->menu();
        $category = $this->selected();
        $categories = MenuCategory::query()->where('menu_id', $menu->id)->orderBy('sort_order')->orderBy('id')->get();
        $ordered = $categories->whereNull('parent_id')->flatMap(fn (MenuCategory $top) => collect([$top])->merge($categories->where('parent_id', $top->id)));

        $placed = collect();
        $candidates = collect();
        if ($category !== null) {
            $links = MenuItemCategory::query()->where('category_id', $category->id)->orderBy('sort_order')->orderBy('id')->get();
            $byId = MenuItem::query()->whereIn('id', $links->pluck('menu_item_id')->all() ?: [0])->with('images.media')->withCount('variants')->get()->keyBy('id');
            $placed = $links->map(fn (MenuItemCategory $l): ?MenuItem => $byId->get($l->menu_item_id))->filter()->values();
            $term = trim($this->search);
            $candidates = MenuItem::query()
                ->where('status', '!=', MenuItemStatus::Archived->value)
                ->whereNotIn('id', $links->pluck('menu_item_id')->all() ?: [0])
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(mb_substr($term, 0, 100), '%_\\').'%'))
                ->orderBy('name')->limit(8)->get();
        }

        return view('livewire.tenant.menu.menu-builder', [
            'tenant' => $this->tenant(),
            'menu' => $menu,
            'categories' => $ordered,
            'selected' => $category,
            'placed' => $placed,
            'candidates' => $candidates,
            'canUpdate' => Gate::allows('update', $menu),
            'canCreateItems' => Gate::allows('create', MenuItem::class),
            'price' => fn (MenuItem $item): string => Money::format((string) $item->base_price, $item->currency),
        ]);
    }

    private function selected(): ?MenuCategory
    {
        return $this->category === '' ? null
            : MenuCategory::query()->where('menu_id', $this->menu()->id)->where('public_id', $this->category)->first();
    }

    /** @return array{0: MenuCategory, 1: MenuItem} */
    private function authorized(string $itemPublicId): array
    {
        Gate::authorize('update', $this->menu());

        return [
            $this->selected() ?? abort(404),
            MenuItem::query()->where('public_id', $itemPublicId)->firstOrFail(),
        ];
    }
}
