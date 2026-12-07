<div class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">{{ __('Colours and style') }}</h2>
            <p class="card-subtitle">{{ __('Changes show in the preview straight away; customers see them after you save.') }}</p>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-4">
            <form wire:submit="save" class="col-lg-6" novalidate>
                <div class="mb-3">
                    <label class="form-label required" for="primary_color">{{ __('Main colour') }}</label>
                    <div class="d-flex gap-2">
                        <input type="color" class="form-control form-control-color" wire:model.live.debounce.250ms="primary_color" aria-label="{{ __('Pick the main colour') }}" value="{{ $preview->primaryColor }}">
                        <input id="primary_color" class="form-control @error('primary_color') is-invalid @enderror" wire:model.live.debounce.400ms="primary_color" maxlength="7" placeholder="#206bc4">
                    </div>
                    @error('primary_color')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    @if ($contrast < 4.5)
                        <div class="text-warning small mt-1">{{ __('Low contrast (:ratio:1). Buttons may be hard to read; a darker colour works better.', ['ratio' => $contrast]) }}</div>
                    @endif
                </div>
                <div class="mb-3">
                    <label class="form-label" for="theme">{{ __('Theme') }}</label>
                    <select id="theme" class="form-select" wire:model.live="theme">
                        @foreach ($themes as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                    </select>
                </div>
                <fieldset @disabled(! $advanced)>
                    <legend class="form-label d-flex align-items-center gap-2">{{ __('Advanced branding') }}
                        @unless ($advanced)<span class="badge bg-secondary-lt">{{ __('Not in your plan') }}</span>@endunless
                    </legend>
                    <div class="mb-3">
                        <label class="form-label" for="secondary_color">{{ __('Accent colour') }}</label>
                        <div class="d-flex gap-2">
                            <input type="color" class="form-control form-control-color" wire:model.live.debounce.250ms="secondary_color" aria-label="{{ __('Pick the accent colour') }}" value="{{ $preview->secondaryColor }}">
                            <input id="secondary_color" class="form-control @error('secondary_color') is-invalid @enderror" wire:model.live.debounce.400ms="secondary_color" maxlength="7" placeholder="{{ __('Same as main colour') }}">
                        </div>
                        @error('secondary_color')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="layout">{{ __('Menu layout') }}</label>
                        <select id="layout" class="form-select" wire:model.live="layout">
                            @foreach ($layouts as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                        </select>
                        @error('layout')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="font">{{ __('Font') }}</label>
                        <select id="font" class="form-select" wire:model.live="font">
                            @foreach ($fonts as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                        </select>
                    </div>
                    @unless ($advanced)
                        <p class="small text-secondary">{{ __('Upgrade to a plan with advanced branding to change these. Your saved choices are kept.') }}</p>
                    @endunless
                </fieldset>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save branding') }}</button>
                    <button type="button" class="btn btn-link" wire:click="resetToSaved">{{ __('Undo changes') }}</button>
                </div>
            </form>
            <div class="col-lg-6">
                <div class="text-secondary small mb-2">{{ __('Preview') }}</div>
                @include('partials.branding-preview', ['preview' => $preview, 'tenant' => $tenant])
            </div>
        </div>
    </div>
</div>
