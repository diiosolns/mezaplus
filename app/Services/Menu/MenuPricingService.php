<?php

namespace App\Services\Menu;

use App\DTOs\Menu\ResolvedPrice;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Menu\OptionStatus;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemBranch;
use App\Models\Menu\MenuItemVariant;
use App\Models\Menu\VariantBranchPrice;
use App\Models\Tenancy\Branch;
use App\Support\Money;
use InvalidArgumentException;

/**
 * SRS §10 MenuPricingService::resolve(item, branch, variant) (ADR-0016).
 *
 * - Without a size: the branch price (menu_item_branches.price_override) replaces the base
 *   price; otherwise the base price.
 * - With a size: the branch size price (variant_branch_prices.price) replaces the size price;
 *   otherwise the size price. The item's branch price does not apply to sizes.
 * - Available: the item is active and not switched off at the branch; for a size, also the
 *   size is active and not switched off at the branch. Without a branch, base values apply.
 *
 * Uses eager-loaded branchOverrides / variants.branchPrices when present.
 */
class MenuPricingService
{
    public function resolve(MenuItem $item, ?Branch $branch = null, ?MenuItemVariant $variant = null): ResolvedPrice
    {
        $override = $branch !== null ? $this->itemOverride($item, $branch) : null;
        $itemAvailable = $item->status === MenuItemStatus::Active && ($override === null || $override->is_available);

        if ($variant === null) {
            return $override?->price_override !== null
                ? new ResolvedPrice((string) $override->price_override, $item->currency, 'branch', $itemAvailable)
                : new ResolvedPrice((string) $item->base_price, $item->currency, 'base', $itemAvailable);
        }

        if ($variant->menu_item_id !== $item->id) {
            throw new InvalidArgumentException('The size does not belong to this item.');
        }

        $variantOverride = $branch !== null ? $this->variantOverride($variant, $branch) : null;
        $available = $itemAvailable && $variant->status === OptionStatus::Active && ($variantOverride === null || $variantOverride->is_available);

        return $variantOverride?->price !== null
            ? new ResolvedPrice((string) $variantOverride->price, $item->currency, 'variant_branch', $available)
            : new ResolvedPrice((string) $variant->price, $item->currency, 'variant', $available);
    }

    /**
     * Available sizes with their prices at the branch, and the lowest price shown as "from".
     *
     * @return array{price: ResolvedPrice, variants: list<array{variant: MenuItemVariant, price: ResolvedPrice}>, from: ?string}
     */
    public function forDisplay(MenuItem $item, ?Branch $branch = null): array
    {
        $variants = [];
        foreach ($item->relationLoaded('variants') ? $item->variants : $item->variants()->get() as $variant) {
            $price = $this->resolve($item, $branch, $variant);
            if ($price->available) {
                $variants[] = ['variant' => $variant, 'price' => $price];
            }
        }

        $cents = array_map(fn (array $v): int => Money::toCents($v['price']->amount), $variants);

        return [
            'price' => $this->resolve($item, $branch),
            'variants' => $variants,
            'from' => $cents === [] ? null : Money::fromCents(min($cents)),
        ];
    }

    private function itemOverride(MenuItem $item, Branch $branch): ?MenuItemBranch
    {
        return $item->relationLoaded('branchOverrides')
            ? $item->branchOverrides->firstWhere('branch_id', $branch->id)
            : MenuItemBranch::query()->where('menu_item_id', $item->id)->where('branch_id', $branch->id)->first();
    }

    private function variantOverride(MenuItemVariant $variant, Branch $branch): ?VariantBranchPrice
    {
        return $variant->relationLoaded('branchPrices')
            ? $variant->branchPrices->firstWhere('branch_id', $branch->id)
            : VariantBranchPrice::query()->where('variant_id', $variant->id)->where('branch_id', $branch->id)->first();
    }
}
