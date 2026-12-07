<?php

namespace App\Livewire\Tenant\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Enums\Menu\OptionStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Livewire\Concerns\TenantAware;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\ModifierGroup;
use App\Services\Menu\DietaryTagService;
use App\Services\Menu\MenuItemService;
use App\Support\Locales;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 MenuItemForm: an item's name, description, price, sizes, translations, categories
 * (in any of the restaurant's menus), dietary tags, allergens, modifier groups, preparation
 * time and featured flag (ADR-0016). Creating an item takes a place in the plan's item limit.
 */
class MenuItemForm extends Component
{
    use TenantAware;

    #[Locked]
    public ?string $itemPublicId = null;

    public string $name = '';

    public string $description = '';

    public string $base_price = '';

    public string $preparation_minutes = '';

    public bool $is_featured = false;

    public string $status = 'active';

    /** @var array<string, array{name: ?string, description: ?string}> */
    public array $translations = [];

    /** @var list<string> */
    public array $categories = [];

    /** @var list<string> */
    public array $dietary_tags = [];

    /** @var list<string> */
    public array $allergens = [];

    /** @var list<string> */
    public array $modifier_groups = [];

    /** @var list<array{public_id: ?string, name: string, translations: array<string, ?string>, price: string, status: string}> */
    public array $variants = [];

    public function mount(?MenuItem $item = null): void
    {
        if ($item?->exists) {
            Gate::authorize('update', $item);
            $this->fillFrom($item->load(['translations', 'categories', 'dietaryTags', 'allergens', 'modifierGroups', 'variants']));
        } else {
            Gate::authorize('create', MenuItem::class);
            $this->translations = $this->blankTranslations();
        }
    }

    public function addVariant(): void
    {
        if (count($this->variants) < (int) config('menu.max_variants_per_item', 10)) {
            $this->variants[] = $this->blankVariant();
        }
    }

    public function removeVariant(int $index): void
    {
        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    public function save(MenuItemService $items): mixed
    {
        $item = $this->itemPublicId !== null ? MenuItem::query()->where('public_id', $this->itemPublicId)->firstOrFail() : null;
        $item !== null ? Gate::authorize('update', $item) : Gate::authorize('create', MenuItem::class);
        $max = (int) config('menu.max_description_length', 1000);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:'.$max],
            'base_price' => ['required', 'string', 'max:20'],
            'preparation_minutes' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('menu.max_preparation_minutes', 240)],
            'is_featured' => ['boolean'],
            'status' => ['required', Rule::in([MenuItemStatus::Active->value, MenuItemStatus::Hidden->value])],
            'translations' => ['array'],
            'translations.*.name' => ['nullable', 'string', 'max:150'],
            'translations.*.description' => ['nullable', 'string', 'max:'.$max],
            'categories' => ['array', 'max:200'],
            'categories.*' => ['string', 'max:26'],
            'dietary_tags' => ['array', 'max:50'],
            'dietary_tags.*' => ['string', 'max:20'],
            'allergens' => ['array', 'max:20'],
            'allergens.*' => ['string', 'max:30'],
            'modifier_groups' => ['array', 'max:50'],
            'modifier_groups.*' => ['string', 'max:26'],
            'variants' => ['array', 'max:'.(int) config('menu.max_variants_per_item', 10)],
            'variants.*.name' => ['nullable', 'string', 'max:80'],
            'variants.*.translations.*' => ['nullable', 'string', 'max:80'],
            'variants.*.price' => ['nullable', 'string', 'max:20'],
            'variants.*.status' => ['nullable', Rule::enum(OptionStatus::class)],
        ], [], [
            'base_price' => __('Price'),
            'preparation_minutes' => __('Preparation time'),
        ]);
        $data['variants'] = $this->variants;
        if ($item?->status === MenuItemStatus::Archived) {
            unset($data['status']);
        }

        try {
            $saved = $item !== null ? $items->update($item, $data, auth()->user()) : $items->create($data, auth()->user());
        } catch (MenuRuleViolation $e) {
            $this->addError($e->field ?? 'name', $e->getMessage());

            return null;
        } catch (QuotaExceeded|SubscriptionRestricted $e) {
            $this->addError('name', $e->getMessage());

            return null;
        }

        session()->flash('status', $item === null ? __('Item created. You can add photos now.') : __('Item saved.'));

        return $this->redirectRoute('tenant.menu-items.edit', ['tenant' => $this->tenant(), 'item' => $saved]);
    }

    public function render(DietaryTagService $tags): View
    {
        $menus = Menu::query()->orderBy('sort_order')->orderBy('id')->get();
        $categories = MenuCategory::query()->whereIn('menu_id', $menus->modelKeys() ?: [0])->orderBy('sort_order')->orderBy('id')->get();

        return view('livewire.tenant.menu.menu-item-form', [
            'tenant' => $this->tenant(),
            'menus' => $menus->map(fn (Menu $menu): array => [
                'menu' => $menu,
                'categories' => $categories->where('menu_id', $menu->id)->whereNull('parent_id')
                    ->flatMap(fn (MenuCategory $top) => collect([$top])->merge($categories->where('parent_id', $top->id))),
            ])->filter(fn (array $m): bool => $m['categories']->isNotEmpty()),
            'tags' => $tags->all(),
            'allergenList' => $tags->allergens(),
            'groups' => ModifierGroup::query()->orderBy('name')->get(),
            'otherLocales' => $this->otherLocales(),
            'statuses' => [MenuItemStatus::Active, MenuItemStatus::Hidden],
            'variantStatuses' => OptionStatus::cases(),
            'currency' => $this->tenant()->currency,
            'archived' => $this->itemPublicId !== null && $this->status === MenuItemStatus::Archived->value,
        ]);
    }

    private function fillFrom(MenuItem $item): void
    {
        $this->itemPublicId = $item->public_id;
        $this->name = $item->name;
        $this->description = (string) $item->description;
        $this->base_price = (string) $item->base_price;
        $this->preparation_minutes = (string) $item->preparation_minutes;
        $this->is_featured = $item->is_featured;
        $this->status = $item->status->value;
        $this->translations = $this->blankTranslations();
        foreach ($item->translations as $t) {
            if (isset($this->translations[$t->locale])) {
                $this->translations[$t->locale] = ['name' => $t->name, 'description' => $t->description];
            }
        }
        $this->categories = $item->categories->pluck('public_id')->all();
        $this->dietary_tags = $item->dietaryTags->map(fn ($t): string => (string) $t->id)->all();
        $this->allergens = $item->allergens->pluck('code')->all();
        $this->modifier_groups = $item->modifierGroups->pluck('public_id')->all();
        $this->variants = $item->variants->map(fn ($v): array => [
            'public_id' => $v->public_id,
            'name' => $v->name,
            'translations' => array_merge(array_fill_keys(array_keys($this->otherLocales()), null), (array) $v->translations),
            'price' => (string) $v->price,
            'status' => $v->status->value,
        ])->all();
    }

    /** @return array<string, array{name: ?string, description: ?string}> */
    private function blankTranslations(): array
    {
        return array_map(fn (): array => ['name' => null, 'description' => null], $this->otherLocales());
    }

    /** @return array{public_id: null, name: string, translations: array<string, null>, price: string, status: string} */
    private function blankVariant(): array
    {
        return ['public_id' => null, 'name' => '', 'translations' => array_fill_keys(array_keys($this->otherLocales()), null), 'price' => '', 'status' => OptionStatus::Active->value];
    }

    /** @return array<string, string> */
    private function otherLocales(): array
    {
        return array_diff_key(Locales::supported(), [$this->tenant()->locale => true]);
    }
}
