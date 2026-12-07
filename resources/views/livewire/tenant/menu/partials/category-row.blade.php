<div class="d-flex flex-wrap align-items-center gap-2">
    @if ($canUpdate)<i class="ti ti-grip-vertical text-secondary" aria-hidden="true" style="cursor: grab"></i>@endif
    <div class="flex-fill" style="min-width: 10rem">
        <span class="fw-medium">{{ $category->name }}</span>
        @if ($category->status === \App\Enums\Menu\CategoryStatus::Hidden)
            <span class="badge bg-secondary-lt ms-1">{{ $category->status->label() }}</span>
        @endif
        <span class="d-block text-secondary small">{{ trans_choice(':count item|:count items', $counts[$category->id] ?? 0) }}</span>
    </div>
    @if ($canUpdate)
        <div class="btn-list ms-auto">
            <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" wire:click="move('{{ $category->public_id }}', 'up')" @disabled($first) aria-label="{{ __('Move :name up', ['name' => $category->name]) }}"><i class="ti ti-arrow-up" aria-hidden="true"></i></button>
            <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" wire:click="move('{{ $category->public_id }}', 'down')" @disabled($last) aria-label="{{ __('Move :name down', ['name' => $category->name]) }}"><i class="ti ti-arrow-down" aria-hidden="true"></i></button>
            @if ($category->parent_id === null)
                <button type="button" class="btn btn-sm btn-ghost-primary" wire:click="create('{{ $category->public_id }}')">{{ __('Add subcategory') }}</button>
            @endif
            <button type="button" class="btn btn-sm btn-ghost-primary" wire:click="edit('{{ $category->public_id }}')">{{ __('Edit') }}</button>
            <button type="button" class="btn btn-sm btn-ghost-danger" wire:click="delete('{{ $category->public_id }}')" wire:confirm="{{ __('Delete this category? Its items stay in your item library.') }}">{{ __('Delete') }}</button>
        </div>
    @endif
</div>
