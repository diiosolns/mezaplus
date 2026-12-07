<form wire:submit="save" novalidate>
    @if ($archived)
        <div class="alert alert-warning" role="alert">{{ __('This item is archived. Restore it from the item library to show it again.') }}</div>
    @endif
    <div class="card mb-3">
        <div class="card-header"><h2 class="card-title">{{ __('Item details') }}</h2></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label required" for="item-name">{{ __('Name') }}</label>
                    <input id="item-name" wire:model="name" class="form-control @error('name') is-invalid @enderror" maxlength="150" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label required" for="item-price">{{ __('Price (:currency)', ['currency' => $currency]) }}</label>
                    <input id="item-price" wire:model="base_price" inputmode="decimal" class="form-control @error('base_price') is-invalid @enderror" placeholder="5000" required>
                    @error('base_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-hint">{{ __('If the item has sizes, each size has its own price.') }}</div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="item-description">{{ __('Description') }}</label>
                    <textarea id="item-description" wire:model="description" rows="3" class="form-control @error('description') is-invalid @enderror" maxlength="{{ config('menu.max_description_length') }}"></textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="item-minutes">{{ __('Preparation time (minutes)') }}</label>
                    <input id="item-minutes" type="number" min="1" max="{{ config('menu.max_preparation_minutes') }}" wire:model="preparation_minutes" class="form-control @error('preparation_minutes') is-invalid @enderror">
                    @error('preparation_minutes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="item-status">{{ __('Status') }}</label>
                    <select id="item-status" wire:model="status" class="form-select @error('status') is-invalid @enderror" @disabled($archived)>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <label class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" wire:model="is_featured">
                        <span class="form-check-label">{{ __('Featured item') }}</span>
                    </label>
                </div>
                @foreach ($otherLocales as $code => $language)
                    <div class="col-md-6">
                        <label class="form-label" for="item-name-{{ $code }}">{{ __('Name in :language', ['language' => $language]) }}</label>
                        <input id="item-name-{{ $code }}" wire:model="translations.{{ $code }}.name" class="form-control @error('translations.'.$code.'.name') is-invalid @enderror" maxlength="150">
                        @error('translations.'.$code.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="item-description-{{ $code }}">{{ __('Description in :language', ['language' => $language]) }}</label>
                        <textarea id="item-description-{{ $code }}" wire:model="translations.{{ $code }}.description" rows="1" class="form-control" maxlength="{{ config('menu.max_description_length') }}"></textarea>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <div>
                <h2 class="card-title">{{ __('Sizes') }}</h2>
                <p class="card-subtitle">{{ __('Optional, e.g. Small / Large. A size price replaces the item price.') }}</p>
            </div>
        </div>
        <div class="card-body">
            @error('variants')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            @foreach ($variants as $i => $variant)
                <div class="row g-2 align-items-end mb-2" wire:key="variant-{{ $variant['public_id'] ?? 'new-'.$i }}">
                    <div class="col-md-3">
                        <label class="form-label" for="variant-name-{{ $i }}">{{ __('Size') }}</label>
                        <input id="variant-name-{{ $i }}" wire:model="variants.{{ $i }}.name" class="form-control @error('variants.'.$i.'.name') is-invalid @enderror" maxlength="80">
                        @error('variants.'.$i.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    @foreach ($otherLocales as $code => $language)
                        <div class="col-md-3">
                            <label class="form-label" for="variant-{{ $code }}-{{ $i }}">{{ __('Size in :language', ['language' => $language]) }}</label>
                            <input id="variant-{{ $code }}-{{ $i }}" wire:model="variants.{{ $i }}.translations.{{ $code }}" class="form-control" maxlength="80">
                        </div>
                    @endforeach
                    <div class="col-md-2">
                        <label class="form-label" for="variant-price-{{ $i }}">{{ __('Price') }}</label>
                        <input id="variant-price-{{ $i }}" wire:model="variants.{{ $i }}.price" inputmode="decimal" class="form-control @error('variants.'.$i.'.price') is-invalid @enderror">
                        @error('variants.'.$i.'.price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="variant-status-{{ $i }}">{{ __('Status') }}</label>
                        <select id="variant-status-{{ $i }}" wire:model="variants.{{ $i }}.status" class="form-select">
                            @foreach ($variantStatuses as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="button" class="btn btn-ghost-danger" wire:click="removeVariant({{ $i }})" aria-label="{{ __('Remove size') }}"><i class="ti ti-trash" aria-hidden="true"></i></button>
                    </div>
                </div>
            @endforeach
            @if (count($variants) < config('menu.max_variants_per_item'))
                <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="addVariant">{{ __('Add size') }}</button>
            @endif
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h2 class="card-title">{{ __('Where it appears') }}</h2></div>
        <div class="card-body">
            @error('categories')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            @forelse ($menus as $entry)
                <fieldset class="mb-3">
                    <legend class="form-label">{{ $entry['menu']->name }} <span class="badge {{ $entry['menu']->status->badgeClass() }} ms-1">{{ $entry['menu']->status->label() }}</span></legend>
                    <div class="d-flex flex-wrap gap-3">
                        @foreach ($entry['categories'] as $category)
                            <label class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" value="{{ $category->public_id }}" wire:model="categories">
                                <span class="form-check-label">@if ($category->parent_id)<i class="ti ti-corner-down-right" aria-hidden="true"></i> @endif{{ $category->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @empty
                <p class="text-secondary mb-0">{{ __('Create categories in a menu to place this item.') }}</p>
            @endforelse
        </div>
    </div>

    <div class="row row-cards mb-3">
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header"><h2 class="card-title">{{ __('Dietary information') }}</h2></div>
                <div class="card-body">
                    @error('dietary_tags')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    <div class="d-flex flex-wrap gap-3">
                        @foreach ($tags as $tag)
                            <label class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" value="{{ $tag->id }}" wire:model="dietary_tags">
                                <span class="form-check-label">{{ $tag->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header"><h2 class="card-title">{{ __('Allergens') }}</h2></div>
                <div class="card-body">
                    @error('allergens')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    <div class="d-flex flex-wrap gap-3">
                        @foreach ($allergenList as $allergen)
                            <label class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" value="{{ $allergen->code }}" wire:model="allergens">
                                <span class="form-check-label">{{ $allergen->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <div>
                <h2 class="card-title">{{ __('Modifier groups') }}</h2>
                <p class="card-subtitle">{{ __('Choices customers can see, such as sauces or extras.') }} <a href="{{ route('tenant.modifier-groups.index', $tenant) }}">{{ __('Manage modifier groups') }}</a></p>
            </div>
        </div>
        <div class="card-body">
            @error('modifier_groups')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
            <div class="d-flex flex-wrap gap-3">
                @forelse ($groups as $group)
                    <label class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" value="{{ $group->public_id }}" wire:model="modifier_groups">
                        <span class="form-check-label">{{ $group->name }}</span>
                    </label>
                @empty
                    <span class="text-secondary">{{ __('No modifier groups yet.') }}</span>
                @endforelse
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 mb-3">
        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save item') }}</button>
        <a href="{{ route('tenant.menu-items.index', $tenant) }}" class="btn btn-outline-secondary">{{ __('Back to items') }}</a>
    </div>
</form>
