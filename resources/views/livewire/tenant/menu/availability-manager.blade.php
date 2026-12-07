<div class="card">
    <div class="card-header">
        <div class="row g-2 w-100">
            <div class="col-md-4">
                <label class="form-label" for="availability-branch">{{ __('Branch') }}</label>
                <select id="availability-branch" wire:model.live="branch" class="form-select">
                    @foreach ($branches as $option)
                        <option value="{{ $option->public_id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-8">
                <label class="form-label" for="availability-search">{{ __('Search items') }}</label>
                <input id="availability-search" type="search" wire:model.live.debounce.300ms="search" class="form-control" maxlength="100" autocomplete="off">
            </div>
        </div>
    </div>
    <div class="card-body border-bottom py-2 text-secondary small">
        {{ __('Leave the branch price empty to use the normal price. Switch an item off when it is sold out at :branch.', ['branch' => $selected->name]) }}
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Item') }}</th>
                    <th class="text-end">{{ __('Normal price') }}</th>
                    <th style="width: 12rem">{{ __('Branch price') }}</th>
                    <th class="w-1">{{ __('Available') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    @php $override = $item->branchOverrides->first(); $itemOn = $override === null || $override->is_available; @endphp
                    <tr wire:key="row-{{ $selected->public_id }}-{{ $item->public_id }}">
                        <td>
                            <span class="fw-medium">{{ $item->name }}</span>
                            @if ($item->status !== \App\Enums\Menu\MenuItemStatus::Active)<span class="badge {{ $item->status->badgeClass() }} ms-1">{{ $item->status->label() }}</span>@endif
                        </td>
                        <td class="text-end text-secondary">{{ $item->variants->isEmpty() ? $money((string) $item->base_price, $item->currency) : '—' }}</td>
                        <td>
                            @if ($item->variants->isEmpty())
                                <input type="text" inputmode="decimal" class="form-control form-control-sm @error('price.'.$item->public_id) is-invalid @enderror"
                                    value="{{ $override?->price_override }}" aria-label="{{ __('Branch price for :name', ['name' => $item->name]) }}"
                                    wire:change="saveItemPrice('{{ $item->public_id }}', $event.target.value)">
                                @error('price.'.$item->public_id)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @endif
                        </td>
                        <td>
                            <label class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" @checked($itemOn) wire:click="toggleItem('{{ $item->public_id }}')" aria-label="{{ __(':name available at this branch', ['name' => $item->name]) }}">
                            </label>
                        </td>
                    </tr>
                    @foreach ($item->variants as $variant)
                        @php $vRow = $variant->branchPrices->first(); @endphp
                        <tr wire:key="row-{{ $selected->public_id }}-{{ $variant->public_id }}" class="bg-body-tertiary">
                            <td class="ps-5 text-secondary"><i class="ti ti-corner-down-right" aria-hidden="true"></i> {{ $variant->name }}</td>
                            <td class="text-end text-secondary">{{ $money((string) $variant->price, $item->currency) }}</td>
                            <td>
                                <input type="text" inputmode="decimal" class="form-control form-control-sm @error('price.'.$variant->public_id) is-invalid @enderror"
                                    value="{{ $vRow?->price }}" aria-label="{{ __('Branch price for :name', ['name' => $item->name.' — '.$variant->name]) }}"
                                    wire:change="saveVariantPrice('{{ $variant->public_id }}', $event.target.value)">
                                @error('price.'.$variant->public_id)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <label class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" @checked($vRow === null || $vRow->is_available) wire:click="toggleVariant('{{ $variant->public_id }}')" aria-label="{{ __(':name available at this branch', ['name' => $item->name.' — '.$variant->name]) }}">
                                </label>
                            </td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="4" class="text-center text-secondary py-4">{{ __('No items found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($items->hasPages())<div class="card-footer">{{ $items->links() }}</div>@endif
</div>
