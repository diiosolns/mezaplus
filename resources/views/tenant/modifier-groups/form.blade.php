@extends('layouts.tenant')
@section('title', $group ? $group->name : __('New modifier group'))
@section('content')
@php $options = $group?->options->values() ?? collect(); @endphp
<form method="POST" action="{{ $group ? route('tenant.modifier-groups.update', ['tenant' => $tenant, 'group' => $group]) : route('tenant.modifier-groups.store', $tenant) }}" class="card mp-form-wide" novalidate>
    @csrf
    @if ($group) @method('PUT') @endif
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label required" for="name">{{ __('Group name') }}</label>
                <input id="name" name="name" value="{{ old('name', $group?->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="80" placeholder="{{ __('e.g. Choose a sauce') }}" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @foreach ($otherLocales as $code => $language)
                <div class="col-md-4">
                    <label class="form-label" for="translation-{{ $code }}">{{ __('Name in :language', ['language' => $language]) }}</label>
                    <input id="translation-{{ $code }}" name="translations[{{ $code }}]" value="{{ old('translations.'.$code, $group?->translations[$code] ?? '') }}" class="form-control" maxlength="80">
                </div>
            @endforeach
            <div class="col-md-4">
                <label class="form-label" for="status">{{ __('Status') }}</label>
                <select id="status" name="status" class="form-select">
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}" @selected(old('status', $group?->status->value ?? 'active') === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="min_selection">{{ __('Minimum choices') }}</label>
                <input id="min_selection" type="number" min="0" max="20" name="min_selection" value="{{ old('min_selection', $group?->min_selection ?? 0) }}" class="form-control @error('min_selection') is-invalid @enderror">
                @error('min_selection')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-hint">{{ __('0 makes the group optional.') }}</div>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="max_selection">{{ __('Maximum choices') }}</label>
                <input id="max_selection" type="number" min="1" max="20" name="max_selection" value="{{ old('max_selection', $group?->max_selection ?? 1) }}" class="form-control @error('max_selection') is-invalid @enderror">
                @error('max_selection')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <h3 class="mt-4">{{ __('Options') }}</h3>
        @error('options')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
        <p class="text-secondary small">{{ __('Leave a row empty to skip it, or clear its name to remove an option. Extra price is added to the item price.') }}</p>
        @for ($i = 0; $i < $rows; $i++)
            @php $option = $options->get($i); @endphp
            <div class="row g-2 mb-2 align-items-end">
                <input type="hidden" name="options[{{ $i }}][public_id]" value="{{ old('options.'.$i.'.public_id', $option?->public_id) }}">
                <div class="col-md-3">
                    <label class="form-label @if ($i > 0) visually-hidden @endif" for="option-name-{{ $i }}">{{ __('Option') }}</label>
                    <input id="option-name-{{ $i }}" name="options[{{ $i }}][name]" value="{{ old('options.'.$i.'.name', $option?->name) }}" class="form-control @error('options.'.$i.'.name') is-invalid @enderror" maxlength="80">
                    @error('options.'.$i.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @foreach ($otherLocales as $code => $language)
                    <div class="col-md-3">
                        <label class="form-label @if ($i > 0) visually-hidden @endif" for="option-{{ $code }}-{{ $i }}">{{ __('Option in :language', ['language' => $language]) }}</label>
                        <input id="option-{{ $code }}-{{ $i }}" name="options[{{ $i }}][translations][{{ $code }}]" value="{{ old('options.'.$i.'.translations.'.$code, $option?->translations[$code] ?? '') }}" class="form-control" maxlength="80">
                    </div>
                @endforeach
                <div class="col-md-2">
                    <label class="form-label @if ($i > 0) visually-hidden @endif" for="option-price-{{ $i }}">{{ __('Extra price') }}</label>
                    <input id="option-price-{{ $i }}" name="options[{{ $i }}][additional_price]" value="{{ old('options.'.$i.'.additional_price', $option?->additional_price) }}" inputmode="decimal" class="form-control @error('options.'.$i.'.additional_price') is-invalid @enderror" placeholder="0">
                    @error('options.'.$i.'.additional_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label @if ($i > 0) visually-hidden @endif" for="option-status-{{ $i }}">{{ __('Status') }}</label>
                    <select id="option-status-{{ $i }}" name="options[{{ $i }}][status]" class="form-select">
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected(old('options.'.$i.'.status', $option?->status->value ?? 'active') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        @endfor
    </div>
    <div class="card-footer d-flex gap-2">
        <button type="submit" class="btn btn-primary">{{ __('Save group') }}</button>
        <a href="{{ route('tenant.modifier-groups.index', $tenant) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection
