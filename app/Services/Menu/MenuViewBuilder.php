<?php

namespace App\Services\Menu;

use App\Enums\Menu\CategoryStatus;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Menu\OptionStatus;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemCategory;
use App\Models\Tenancy\Branch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds what a customer sees of one menu, for one branch and language (ADR-0016): visible
 * categories (subcategories under visible parents), available items with branch prices,
 * sizes, modifiers, dietary tags, allergens and photo ids. Pure data (arrays of strings), so it
 * can be cached and rendered by the staff preview now and the public pages in Phase 07.
 */
class MenuViewBuilder
{
    public function __construct(private readonly MenuPricingService $pricing) {}

    /** @return array<string, mixed> */
    public function build(Menu $menu, ?Branch $branch, string $locale): array
    {
        $menu->loadMissing('translations');
        $categories = MenuCategory::query()->where('menu_id', $menu->id)->with(['translations', 'image'])
            ->orderBy('sort_order')->orderBy('id')->get();
        $visible = $categories->filter(fn (MenuCategory $c): bool => $c->status === CategoryStatus::Active
            && ($c->parent_id === null || $categories->firstWhere('id', $c->parent_id)?->status === CategoryStatus::Active));

        $links = MenuItemCategory::query()->whereIn('category_id', $visible->modelKeys() ?: [0])->orderBy('sort_order')->orderBy('id')->get();
        $items = MenuItem::query()->whereIn('id', $links->pluck('menu_item_id')->unique()->all() ?: [0])
            ->where('status', MenuItemStatus::Active->value)
            ->with(['translations', 'variants.branchPrices', 'branchOverrides', 'images.media', 'dietaryTags', 'allergens', 'modifierGroups.options'])
            ->get()->keyBy('id');

        $rendered = [];
        foreach ($items as $item) {
            $view = $this->item($item, $branch, $locale);
            if ($view !== null) {
                $rendered[$item->id] = $view;
            }
        }

        $node = function (MenuCategory $category) use ($links, $rendered, $locale): array {
            [$name, $description] = $this->translated($category, $locale);

            return [
                'public_id' => $category->public_id,
                'name' => $name,
                'description' => $description,
                'image' => $category->image?->public_id,
                'items' => $links->where('category_id', $category->id)
                    ->map(fn (MenuItemCategory $l): ?array => $rendered[$l->menu_item_id] ?? null)->filter()->values()->all(),
            ];
        };

        $tree = [];
        foreach ($visible->whereNull('parent_id') as $top) {
            $entry = $node($top);
            $entry['children'] = $visible->where('parent_id', $top->id)->map($node)
                ->filter(fn (array $c): bool => $c['items'] !== [])->values()->all();
            if ($entry['items'] !== [] || $entry['children'] !== []) {
                $tree[] = $entry;
            }
        }

        [$menuName, $menuDescription] = $this->translated($menu, $locale);
        $featured = array_values(array_filter($rendered, fn (array $i): bool => $i['featured']));

        return [
            'public_id' => $menu->public_id,
            'name' => $menuName,
            'description' => $menuDescription,
            'status' => $menu->status->value,
            'locale' => $locale,
            'branch' => $branch?->public_id,
            'categories' => $tree,
            'featured' => $featured,
            'item_count' => count($rendered),
        ];
    }

    /** @return array<string, mixed>|null null when the item is unavailable at the branch */
    private function item(MenuItem $item, ?Branch $branch, string $locale): ?array
    {
        $display = $this->pricing->forDisplay($item, $branch);
        $hasSizes = $item->variants->isNotEmpty();
        // An item with sizes is offered only while at least one size is available there.
        if (! $display['price']->available || ($hasSizes && $display['variants'] === [])) {
            return null;
        }
        [$name, $description] = $this->translated($item, $locale);

        return [
            'public_id' => $item->public_id,
            'name' => $name,
            'description' => $description,
            'price' => $hasSizes
                ? __('from :price', ['price' => Money::format($display['from'], $item->currency)], $locale)
                : $display['price']->formatted(),
            'amount' => $hasSizes ? $display['from'] : $display['price']->amount,
            'currency' => $item->currency,
            'branch_price' => $display['price']->source === 'branch',
            'sizes' => array_map(fn (array $v): array => [
                'name' => $v['variant']->translatedName($locale),
                'price' => $v['price']->formatted(),
                'amount' => $v['price']->amount,
            ], $display['variants']),
            'featured' => $item->is_featured,
            'preparation_minutes' => $item->preparation_minutes,
            'dietary_tags' => $item->dietaryTags->map(fn ($t): string => $t->label($locale))->all(),
            'allergens' => $item->allergens->map(fn ($a): string => __($a->name, [], $locale))->all(),
            'modifiers' => $item->modifierGroups->filter(fn ($g): bool => $g->status === OptionStatus::Active)->map(fn ($g): array => [
                'name' => $g->translatedName($locale),
                'min' => $g->min_selection,
                'max' => $g->max_selection,
                'options' => $g->options->filter(fn ($o): bool => $o->status === OptionStatus::Active)->map(fn ($o): array => [
                    'name' => $o->translatedName($locale),
                    'price' => Money::toCents((string) $o->additional_price) > 0 ? '+ '.Money::format((string) $o->additional_price, $item->currency) : null,
                ])->values()->all(),
            ])->values()->all(),
            'images' => $item->images->map(fn ($i): array => ['media' => $i->media->public_id, 'alt' => $i->media->alt_text ?? $name, 'primary' => $i->is_primary])->all(),
        ];
    }

    /** @return array{0: string, 1: ?string} name and description in $locale, else the base language */
    private function translated(Model $model, string $locale): array
    {
        $translation = $model->translations->firstWhere('locale', $locale);

        return $translation !== null
            ? [$translation->name, $translation->description ?? $model->description]
            : [$model->name, $model->description];
    }
}
