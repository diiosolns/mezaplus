<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ __('Categories') }}</h2>
            <p class="card-subtitle">{{ __('Drag to reorder, or use the arrows. Subcategories sit one level under a category.') }}</p>
        </div>
        @if ($canUpdate && ! $showForm)
            <div class="card-actions">
                <button type="button" class="btn btn-sm btn-primary" wire:click="create">{{ __('Add category') }}</button>
            </div>
        @endif
    </div>
    @error('categories')<div class="alert alert-danger m-3 mb-0" role="alert">{{ $message }}</div>@enderror

    @if ($showForm)
        <form wire:submit="save" class="card-body border-bottom" novalidate>
            <h3 class="h4">{{ $editing ? __('Edit category') : __('New category') }}</h3>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label required" for="category-name">{{ __('Name') }}</label>
                    <input id="category-name" wire:model="name" class="form-control @error('name') is-invalid @enderror" maxlength="120" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="category-parent">{{ __('Inside') }}</label>
                    <select id="category-parent" wire:model="parent" class="form-select @error('parent') is-invalid @enderror">
                        <option value="">{{ __('— Top level —') }}</option>
                        @foreach ($parents as $option)
                            <option value="{{ $option->public_id }}">{{ $option->name }}</option>
                        @endforeach
                    </select>
                    @error('parent')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="category-status">{{ __('Status') }}</label>
                    <select id="category-status" wire:model="status" class="form-select">
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="category-description">{{ __('Description') }}</label>
                    <textarea id="category-description" wire:model="description" rows="2" class="form-control @error('description') is-invalid @enderror" maxlength="{{ config('menu.max_description_length') }}"></textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @foreach ($otherLocales as $code => $language)
                    <div class="col-md-6">
                        <label class="form-label" for="category-name-{{ $code }}">{{ __('Name in :language', ['language' => $language]) }}</label>
                        <input id="category-name-{{ $code }}" wire:model="translations.{{ $code }}.name" class="form-control @error('translations.'.$code.'.name') is-invalid @enderror" maxlength="120">
                        @error('translations.'.$code.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="category-description-{{ $code }}">{{ __('Description in :language', ['language' => $language]) }}</label>
                        <input id="category-description-{{ $code }}" wire:model="translations.{{ $code }}.description" class="form-control" maxlength="{{ config('menu.max_description_length') }}">
                    </div>
                @endforeach
            </div>
            <div class="mt-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ __('Save category') }}</button>
                <button type="button" class="btn btn-outline-secondary" wire:click="cancel">{{ __('Cancel') }}</button>
            </div>
        </form>
    @endif

    @php
        $groups = collect($tree)->groupBy(fn ($row) => $row['depth'] === 0 ? '' : $row['category']->parent_id);
        $tops = $groups->get('', collect());
    @endphp
    @if ($tops->isEmpty())
        <div class="card-body text-secondary">{{ __('No categories yet. Add one, such as "Breakfast" or "Drinks".') }}</div>
    @else
        <ul class="list-group list-group-flush" x-data="menuSortable(null)" data-sortable>
            @foreach ($tops as $row)
                @php $category = $row['category']; $children = $groups->get($category->id, collect()); @endphp
                <li class="list-group-item" wire:key="cat-{{ $category->public_id }}" data-id="{{ $category->public_id }}" @if ($canUpdate) draggable="true" @endif>
                    @include('livewire.tenant.menu.partials.category-row', ['category' => $category, 'first' => $loop->first, 'last' => $loop->last])
                    @if ($children->isNotEmpty())
                        <ul class="list-group mt-2 ms-4" x-data="menuSortable(@js($category->public_id))" data-sortable>
                            @foreach ($children as $childRow)
                                <li class="list-group-item" wire:key="cat-{{ $childRow['category']->public_id }}" data-id="{{ $childRow['category']->public_id }}" @if ($canUpdate) draggable="true" @endif>
                                    @include('livewire.tenant.menu.partials.category-row', ['category' => $childRow['category'], 'first' => $loop->first, 'last' => $loop->last])
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>

@script
<script>
    // Native drag-and-drop for one sibling list (no extra library). Dragging stays within the
    // list it started in; the new order is sent to the server, which validates it.
    Alpine.data('menuSortable', (parent) => ({
        dragged: null,
        init() {
            const list = this.$el;
            list.addEventListener('dragstart', (e) => {
                const item = e.target.closest('[data-id]');
                if (!item || item.parentElement !== list) return;
                e.stopPropagation();
                this.dragged = item;
                e.dataTransfer.effectAllowed = 'move';
                item.classList.add('opacity-50');
            });
            list.addEventListener('dragover', (e) => {
                if (!this.dragged) return;
                e.preventDefault();
                e.stopPropagation();
                const over = e.target.closest('[data-id]');
                if (!over || over === this.dragged || over.parentElement !== list) return;
                const rect = over.getBoundingClientRect();
                list.insertBefore(this.dragged, e.clientY > rect.top + rect.height / 2 ? over.nextSibling : over);
            });
            list.addEventListener('dragend', (e) => {
                if (!this.dragged) return;
                e.stopPropagation();
                this.dragged.classList.remove('opacity-50');
                this.dragged = null;
                const ids = [...list.children].map((el) => el.dataset.id).filter(Boolean);
                $wire.reorder(parent, ids);
            });
        },
    }));
</script>
@endscript
