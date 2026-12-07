@foreach ($otherLocales as $code => $language)
    <div class="mb-3">
        <label class="form-label" for="{{ $prefix }}-name-{{ $code }}">{{ __('Name in :language', ['language' => $language]) }}</label>
        <input id="{{ $prefix }}-name-{{ $code }}" name="translations[{{ $code }}][name]" value="{{ old('translations.'.$code.'.name', $values[$code]['name'] ?? '') }}" class="form-control @error('translations.'.$code.'.name') is-invalid @enderror" maxlength="120">
        @error('translations.'.$code.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-hint">{{ __('Optional. Customers reading :language see the main name when this is empty.', ['language' => $language]) }}</div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="{{ $prefix }}-description-{{ $code }}">{{ __('Description in :language', ['language' => $language]) }}</label>
        <textarea id="{{ $prefix }}-description-{{ $code }}" name="translations[{{ $code }}][description]" rows="2" class="form-control" maxlength="{{ config('menu.max_description_length') }}">{{ old('translations.'.$code.'.description', $values[$code]['description'] ?? '') }}</textarea>
    </div>
@endforeach
