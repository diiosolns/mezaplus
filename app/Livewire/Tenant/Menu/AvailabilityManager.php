<?php

namespace App\Livewire\Tenant\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Livewire\Concerns\TenantAware;
use App\Models\Menu\Menu;
use App\Models\Menu\MenuItem;
use App\Models\Menu\MenuItemBranch;
use App\Models\Menu\MenuItemVariant;
use App\Models\Menu\VariantBranchPrice;
use App\Models\Tenancy\Branch;
use App\Services\Menu\MenuBranchOverrideService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * SRS §10.3 AvailabilityManager: per-branch "sold out" switches and branch prices for items
 * and sizes (ADR-0016). A branch price replaces the base (or size) price at that branch only.
 * Members limited to some branches see and change only those branches.
 */
class AvailabilityManager extends Component
{
    use TenantAware, WithPagination;

    public string $branch = '';

    public string $search = '';

    public function mount(): void
    {
        $branches = $this->branches();
        abort_if($branches->isEmpty(), 403);
        $this->branch = (string) $branches->first()->public_id;
    }

    public function updatedBranch(): void
    {
        $this->resetPage();
        $this->resetValidation();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function toggleItem(string $itemPublicId, MenuBranchOverrideService $overrides): void
    {
        $branch = $this->selectedBranch();
        $item = MenuItem::query()->where('public_id', $itemPublicId)->firstOrFail();
        $row = MenuItemBranch::query()->where('menu_item_id', $item->id)->where('branch_id', $branch->id)->first();
        $overrides->setItemAvailability($item, $branch, ! ($row === null || $row->is_available), auth()->user());
    }

    public function saveItemPrice(string $itemPublicId, string $price, MenuBranchOverrideService $overrides): void
    {
        $branch = $this->selectedBranch();
        $item = MenuItem::query()->where('public_id', $itemPublicId)->firstOrFail();
        $row = MenuItemBranch::query()->where('menu_item_id', $item->id)->where('branch_id', $branch->id)->first();
        $this->attempt("price.$itemPublicId", fn () => $overrides->setItem($item, $branch, mb_substr($price, 0, 20), $row === null || $row->is_available, auth()->user()));
    }

    public function toggleVariant(string $variantPublicId, MenuBranchOverrideService $overrides): void
    {
        $branch = $this->selectedBranch();
        $variant = MenuItemVariant::query()->where('public_id', $variantPublicId)->firstOrFail();
        $row = VariantBranchPrice::query()->where('variant_id', $variant->id)->where('branch_id', $branch->id)->first();
        $overrides->setVariant($variant, $branch, $row?->price !== null ? (string) $row->price : null, ! ($row === null || $row->is_available), auth()->user());
    }

    public function saveVariantPrice(string $variantPublicId, string $price, MenuBranchOverrideService $overrides): void
    {
        $branch = $this->selectedBranch();
        $variant = MenuItemVariant::query()->where('public_id', $variantPublicId)->firstOrFail();
        $row = VariantBranchPrice::query()->where('variant_id', $variant->id)->where('branch_id', $branch->id)->first();
        $this->attempt("price.$variantPublicId", fn () => $overrides->setVariant($variant, $branch, mb_substr($price, 0, 20), $row === null || $row->is_available, auth()->user()));
    }

    public function render(): View
    {
        $branch = $this->selectedBranch();
        $term = trim($this->search);

        return view('livewire.tenant.menu.availability-manager', [
            'branches' => $this->branches(),
            'selected' => $branch,
            'items' => MenuItem::query()
                ->where('status', '!=', MenuItemStatus::Archived->value)
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(mb_substr($term, 0, 100), '%_\\').'%'))
                ->with([
                    'variants.branchPrices' => fn ($q) => $q->where('branch_id', $branch->id),
                    'branchOverrides' => fn ($q) => $q->where('branch_id', $branch->id),
                ])
                ->orderBy('name')->paginate(25),
            'money' => fn (?string $amount, string $currency): string => $amount === null ? '' : Money::format($amount, $currency),
        ]);
    }

    /**
     * Active branches this member may manage menu availability for.
     *
     * @return Collection<int, Branch>
     */
    private function branches(): Collection
    {
        return Branch::query()->where('status', 'active')->orderByDesc('is_primary')->orderBy('name')->get()
            ->filter(fn (Branch $b): bool => Gate::allows('setBranchAvailability', [Menu::class, $b]))->values();
    }

    private function selectedBranch(): Branch
    {
        $branch = Branch::query()->where('public_id', $this->branch)->first();
        abort_if($branch === null || ! Gate::allows('setBranchAvailability', [Menu::class, $branch]), 403);

        return $branch;
    }

    private function attempt(string $field, callable $action): void
    {
        $this->resetErrorBag($field);
        try {
            $action();
        } catch (MenuRuleViolation $e) {
            $this->addError($field, $e->getMessage());
        }
    }
}
