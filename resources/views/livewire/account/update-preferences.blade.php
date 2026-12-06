<div class="card">
    <form wire:submit="save" novalidate>
        <div class="card-header"><h2 class="card-title">{{ __('Preferences') }}</h2></div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label" for="pref-locale">{{ __('Language') }}</label>
                <select id="pref-locale" wire:model="locale" class="form-select @error('locale') is-invalid @enderror">
                    @foreach ($locales as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('locale')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
                <label class="form-label" for="pref-theme">{{ __('Theme') }}</label>
                <select id="pref-theme" wire:model="theme" class="form-select @error('theme') is-invalid @enderror">
                    <option value="light">{{ __('Light') }}</option>
                    <option value="dark">{{ __('Dark') }}</option>
                    <option value="auto">{{ __('System') }}</option>
                </select>
                @error('theme')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <p class="text-secondary small mb-0">{{ __('Times are shown in East Africa Time (Africa/Dar_es_Salaam).') }}</p>
        </div>
        <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Save preferences') }}</button>
        </div>
    </form>
</div>
