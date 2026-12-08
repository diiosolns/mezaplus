<form wire:submit="save" class="row row-cards">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title">{{ $programPublicId ? __('Edit loyalty programme') : __('New loyalty programme') }}</h2></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label required" for="p-name">{{ __('Name') }}</label>
                    <input id="p-name" wire:model="name" class="form-control @error('name') is-invalid @enderror" maxlength="80" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="p-description">{{ __('Description for customers') }}</label>
                    <textarea id="p-description" wire:model="description" rows="2" class="form-control @error('description') is-invalid @enderror" maxlength="500"></textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <fieldset class="mb-3">
                    <legend class="form-label required">{{ __('Customers collect') }}</legend>
                    @foreach ($types as $type)
                        @php($ok = in_array($type, $allowedTypes, true))
                        <label class="form-check">
                            <input type="radio" class="form-check-input" wire:model.live="program_type" value="{{ $type->value }}" @disabled($typeLocked || ! $ok)>
                            <span class="form-check-label">{{ $type->label() }} @unless ($ok)<span class="badge bg-secondary-lt ms-1">{{ __('Not in your plan') }}</span>@endunless</span>
                        </label>
                    @endforeach
                    @if ($typeLocked)<div class="form-hint">{{ __('Customers have joined: the programme type can no longer change.') }}</div>@endif
                    @error('program_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </fieldset>

                @if ($program_type === 'points')
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label required" for="p-rate">{{ __('Points') }}</label>
                            <input id="p-rate" wire:model.live.debounce.400ms="earning_rate" inputmode="numeric" class="form-control @error('earning_rate') is-invalid @enderror" required>
                            @error('earning_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label required" for="p-unit">{{ __('For every (TZS spent)') }}</label>
                            <input id="p-unit" wire:model.live.debounce.400ms="spend_unit" inputmode="decimal" class="form-control @error('spend_unit') is-invalid @enderror" required>
                            @error('spend_unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="form-hint mb-3">{{ __('Points are counted on the amount paid after vouchers, rounded down to whole spend units.') }}</div>
                @else
                    <div class="mb-3">
                        <label class="form-label required" for="p-rate">{{ __('Stamps per visit') }}</label>
                        <input id="p-rate" wire:model.live.debounce.400ms="earning_rate" inputmode="numeric" class="form-control @error('earning_rate') is-invalid @enderror" required>
                        @error('earning_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('At most one stamp visit per customer per branch per day.') }}</div>
                    </div>
                @endif

                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="p-min">{{ __('Minimum spend (optional)') }}</label>
                        <input id="p-min" wire:model.live.debounce.400ms="min_spend" inputmode="decimal" class="form-control @error('min_spend') is-invalid @enderror">
                        @error('min_spend')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="p-expiry">{{ __('Expire after (days, optional)') }}</label>
                        <input id="p-expiry" wire:model="expiry_days" inputmode="numeric" class="form-control @error('expiry_days') is-invalid @enderror">
                        @error('expiry_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('Leave empty so they never expire. Only unused units expire; a change applies to new earnings.') }}</div>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label" for="p-welcome">{{ __('Welcome bonus (optional)') }}</label>
                        <input id="p-welcome" wire:model="welcome_bonus" inputmode="numeric" class="form-control @error('welcome_bonus') is-invalid @enderror">
                        @error('welcome_bonus')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('Given once, with the first earning.') }}</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label" for="p-birthday">{{ __('Birthday bonus (optional)') }}</label>
                        <input id="p-birthday" wire:model="birthday_bonus" inputmode="numeric" class="form-control @error('birthday_bonus') is-invalid @enderror">
                        @error('birthday_bonus')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-hint">{{ __('Once a year, on a visit within 7 days of the birthday (birthday saved at least 30 days earlier).') }}</div>
                    </div>
                </div>

                <fieldset>
                    <legend class="form-label required">{{ __('Branches') }}</legend>
                    @forelse ($branchOptions as $branch)
                        <label class="form-check">
                            <input type="checkbox" class="form-check-input" wire:model="branches" value="{{ $branch->public_id }}">
                            <span class="form-check-label">{{ $branch->name }}</span>
                        </label>
                    @empty
                        <div class="text-secondary small">{{ __('Add an active branch first.') }}</div>
                    @endforelse
                    <div class="form-hint">{{ __('Customers earn only at these branches; rewards can be used at any of them.') }}</div>
                    @error('branches')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </fieldset>
            </div>
            <div class="card-footer d-flex gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save') }}</button>
                <a href="{{ route('tenant.loyalty.index', app(\App\Support\TenantContext::class)->tenant()) }}" class="btn btn-link">{{ __('Cancel') }}</a>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">{{ __('Example') }}</h3></div>
            <div class="card-body">
                @if ($program_type === 'points')
                    <label class="form-label" for="p-example">{{ __('Purchase amount') }}</label>
                    <input id="p-example" wire:model.live.debounce.400ms="example" inputmode="decimal" class="form-control mb-2">
                @endif
                <p class="mb-0" aria-live="polite">{{ $preview ?? __('Fill in the earning rule to see an example.') }}</p>
            </div>
        </div>
    </div>
</form>
