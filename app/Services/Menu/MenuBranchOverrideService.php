<?php

namespace App\Services\Menu;

use App\Events\Menu\MenuItemUpdated;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemBranch;
use App\Models\Menu\MenuItemVariant;
use App\Models\Menu\VariantBranchPrice;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Branch prices and availability (SRS §04 "branch overrides take precedence", ADR-0016),
 * used by the AvailabilityManager. Callers authorize menus.update for that branch, so
 * branch-scoped staff can manage their own branches only. A row that no longer overrides
 * anything (no price, available) is removed.
 */
class MenuBranchOverrideService
{
    public function __construct(private readonly AuditService $audit) {}

    public function setItem(MenuItem $item, Branch $branch, ?string $price, bool $available, User $actor): void
    {
        $price = MenuInput::nullablePrice($price, 'price');

        $this->retrying(fn () => DB::transaction(function () use ($item, $branch, $price, $available, $actor): void {
            $row = MenuItemBranch::query()->where('menu_item_id', $item->id)->where('branch_id', $branch->id)->lockForUpdate()->first();
            $this->apply($row ?? new MenuItemBranch, ['menu_item_id' => $item->id, 'branch_id' => $branch->id, 'price_override' => $price, 'is_available' => $available], $price === null && $available);

            $this->audit->record('menu.item_branch_updated', $item, ['branch' => $branch->public_id, 'price' => $price, 'available' => $available], actor: $actor);
            MenuItemUpdated::dispatch($item->tenant_id, $item->id, 'branch');
        }));
    }

    /** Quick "sold out" switch (SRS route menu-items.availability); keeps any branch price. */
    public function setItemAvailability(MenuItem $item, Branch $branch, bool $available, User $actor): void
    {
        $current = MenuItemBranch::query()->where('menu_item_id', $item->id)->where('branch_id', $branch->id)->value('price_override');

        $this->setItem($item, $branch, $current !== null ? (string) $current : null, $available, $actor);
    }

    public function setVariant(MenuItemVariant $variant, Branch $branch, ?string $price, bool $available, User $actor): void
    {
        $price = MenuInput::nullablePrice($price, 'price');

        $this->retrying(fn () => DB::transaction(function () use ($variant, $branch, $price, $available, $actor): void {
            $row = VariantBranchPrice::query()->where('variant_id', $variant->id)->where('branch_id', $branch->id)->lockForUpdate()->first();
            $this->apply($row ?? new VariantBranchPrice, ['variant_id' => $variant->id, 'branch_id' => $branch->id, 'price' => $price, 'is_available' => $available], $price === null && $available);

            $this->audit->record('menu.variant_branch_updated', $variant, ['branch' => $branch->public_id, 'price' => $price, 'available' => $available], actor: $actor);
            MenuItemUpdated::dispatch($variant->tenant_id, $variant->menu_item_id, 'branch');
        }));
    }

    /** @param  array<string, mixed>  $values */
    private function apply(Model $row, array $values, bool $isDefault): void
    {
        if ($isDefault) {
            if ($row->exists) {
                $row->delete();
            }

            return;
        }

        $row->forceFill($values)->save();
    }

    /** Two first-time overrides for the same branch at once: the loser retries as an update. */
    private function retrying(\Closure $callback): void
    {
        try {
            $callback();
        } catch (UniqueConstraintViolationException) {
            $callback();
        }
    }
}
