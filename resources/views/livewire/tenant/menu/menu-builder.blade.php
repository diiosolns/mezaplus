<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ __('Items in this menu') }}</h2>
            <p class="card-subtitle">{{ __('Choose a category, then add items from your item library.') }}</p>
        </div>
        @if ($canCreateItems)
            <div class="card-actions"><a href="{{ route('tenant.menu-items.create', $tenant) }}" class="btn btn-sm btn-outline-primary">{{ __('New item') }}</a></div>
        @endif
    </div>
    @if ($categories->isEmpty())
        <div class="card-body text-secondary">{{ __('Add a category first.') }}</div>
    @else
        <div class="card-body border-bottom">
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="{{ __('Categories') }}">
                @foreach ($categories as $option)
                    <button type="button" wire:key="tab-{{ $option->public_id }}" wire:click="select('{{ $option->public_id }}')"
                        class="btn btn-sm {{ $selected?->is($option) ? 'btn-primary' : 'btn-outline-secondary' }}"
                        @if ($selected?->is($option)) aria-pressed="true" @else aria-pressed="false" @endif>
                        @if ($option->parent_id)<i class="ti ti-corner-down-right me-1" aria-hidden="true"></i>@endif{{ $option->name }}
                    </button>
                @endforeach
            </div>
        </div>
        @if ($selected)
            @if ($placed->isEmpty())
                <div class="card-body text-secondary">{{ __('No items in :category yet.', ['category' => $selected->name]) }}</div>
            @else
                <ul class="list-group list-group-flush" x-data="itemSortable" wire:key="items-{{ $selected->public_id }}">
                    @foreach ($placed as $item)
                        @php $image = $item->images->firstWhere('is_primary', true); @endphp
                        <li class="list-group-item" wire:key="item-{{ $selected->public_id }}-{{ $item->public_id }}" data-id="{{ $item->public_id }}" @if ($canUpdate) draggable="true" @endif>
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                @if ($canUpdate)<i class="ti ti-grip-vertical text-secondary" aria-hidden="true" style="cursor: grab"></i>@endif
                                @if ($image)
                                    <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $image->media]) }}" alt="" class="avatar rounded" width="40" height="40" loading="lazy">
                                @else
                                    <span class="avatar rounded"><i class="ti ti-bowl" aria-hidden="true"></i></span>
                                @endif
                                <div class="flex-fill" style="min-width: 10rem">
                                    <div class="fw-medium">{{ $item->name }}
                                        @if ($item->is_featured)<span class="badge bg-yellow-lt ms-1">{{ __('Featured') }}</span>@endif
                                        @if ($item->status !== \App\Enums\Menu\MenuItemStatus::Active)<span class="badge {{ $item->status->badgeClass() }} ms-1">{{ $item->status->label() }}</span>@endif
                                    </div>
                                    <div class="text-secondary small">{{ $item->variants_count > 0 ? trans_choice(':count size|:count sizes', $item->variants_count) : $price($item) }}</div>
                                </div>
                                @if ($canUpdate)
                                    <div class="btn-list ms-auto">
                                        <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" wire:click="move('{{ $item->public_id }}', 'up')" @disabled($loop->first) aria-label="{{ __('Move :name up', ['name' => $item->name]) }}"><i class="ti ti-arrow-up" aria-hidden="true"></i></button>
                                        <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" wire:click="move('{{ $item->public_id }}', 'down')" @disabled($loop->last) aria-label="{{ __('Move :name down', ['name' => $item->name]) }}"><i class="ti ti-arrow-down" aria-hidden="true"></i></button>
                                        <a href="{{ route('tenant.menu-items.edit', ['tenant' => $tenant, 'item' => $item]) }}" class="btn btn-sm btn-ghost-primary">{{ __('Edit') }}</a>
                                        <button type="button" class="btn btn-sm btn-ghost-danger" wire:click="remove('{{ $item->public_id }}')">{{ __('Remove') }}</button>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($canUpdate)
                <div class="card-body border-top">
                    <label class="form-label" for="item-search">{{ __('Add an item to :category', ['category' => $selected->name]) }}</label>
                    <input id="item-search" type="search" wire:model.live.debounce.300ms="search" class="form-control" placeholder="{{ __('Search your item library') }}" maxlength="100" autocomplete="off">
                    <div class="list-group mt-2">
                        @forelse ($candidates as $candidate)
                            <button type="button" wire:key="add-{{ $candidate->public_id }}" wire:click="add('{{ $candidate->public_id }}')" class="list-group-item list-group-item-action d-flex justify-content-between">
                                <span><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ $candidate->name }}</span>
                                <span class="text-secondary">{{ $price($candidate) }}</span>
                            </button>
                        @empty
                            <div class="text-secondary small">{{ __('No other items found.') }}</div>
                        @endforelse
                    </div>
                </div>
                <div class="card-footer">
                    <form method="POST" action="{{ route('tenant.menus.categories.image.store', ['tenant' => $tenant, 'menu' => $menu, 'category' => $selected]) }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-end gap-2">
                        @csrf
                        <div class="flex-fill" style="min-width: 10rem">
                            <label class="form-label" for="category-image">{{ __('Image for :category', ['category' => $selected->name]) }}</label>
                            <input id="category-image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control @error('image', 'category_image') is-invalid @enderror" required>
                            @error('image', 'category_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-outline-primary">{{ __('Upload') }}</button>
                    </form>
                    @if ($selected->image_id)
                        <form method="POST" action="{{ route('tenant.menus.categories.image.destroy', ['tenant' => $tenant, 'menu' => $menu, 'category' => $selected]) }}" class="mt-2">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-ghost-danger">{{ __('Remove category image') }}</button>
                        </form>
                    @endif
                </div>
            @endif
        @endif
    @endif
</div>

@script
<script>
    Alpine.data('itemSortable', () => ({
        dragged: null,
        init() {
            const list = this.$el;
            list.addEventListener('dragstart', (e) => {
                const item = e.target.closest('[data-id]');
                if (!item) return;
                this.dragged = item;
                e.dataTransfer.effectAllowed = 'move';
                item.classList.add('opacity-50');
            });
            list.addEventListener('dragover', (e) => {
                if (!this.dragged) return;
                e.preventDefault();
                const over = e.target.closest('[data-id]');
                if (!over || over === this.dragged) return;
                const rect = over.getBoundingClientRect();
                list.insertBefore(this.dragged, e.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
            });
            list.addEventListener('dragend', () => {
                if (!this.dragged) return;
                this.dragged.classList.remove('opacity-50');
                this.dragged = null;
                $wire.reorder([...list.children].map((el) => el.dataset.id).filter(Boolean));
            });
        },
    }));
</script>
@endscript
