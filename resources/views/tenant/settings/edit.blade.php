@extends('layouts.tenant')
@section('title', __('Restaurant settings'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-7">
        <form method="POST" action="{{ route('tenant.settings.profile', $tenant) }}" class="card" novalidate>
            @csrf @method('PUT')
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ __('Restaurant profile') }}</h2>
                    <p class="card-subtitle">{{ __('What customers see on your menu page.') }}</p>
                </div>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label required" for="display_name">{{ __('Name shown to customers') }}</label>
                    <input id="display_name" name="display_name" value="{{ old('display_name', $profile->display_name) }}" maxlength="150" class="form-control @error('display_name') is-invalid @enderror" required>
                    @error('display_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="description">{{ __('Short description') }}</label>
                    <textarea id="description" name="description" rows="3" maxlength="1000" class="form-control @error('description') is-invalid @enderror" placeholder="{{ __('e.g. Coastal Swahili dishes and fresh juices since 2010.') }}">{{ old('description', $profile->description) }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="phone">{{ __('Phone for customers') }}</label>
                        <input id="phone" type="tel" name="phone" value="{{ old('phone', $profile->phone) }}" maxlength="20" class="form-control @error('phone') is-invalid @enderror" placeholder="+255 7XX XXX XXX">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="email">{{ __('Email for customers') }}</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $profile->email) }}" maxlength="191" class="form-control @error('email') is-invalid @enderror">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="website">{{ __('Website') }}</label>
                    <input id="website" type="url" name="website" value="{{ old('website', $profile->website) }}" maxlength="255" class="form-control @error('website') is-invalid @enderror" placeholder="https://">
                    @error('website')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="form-label required" for="timezone">{{ __('Timezone') }}</label>
                    <select id="timezone" name="timezone" class="form-select @error('timezone') is-invalid @enderror">
                        @foreach ($timezones as $zone)
                            <option value="{{ $zone }}" @selected(old('timezone', $tenant->timezone) === $zone)>{{ $zone }}</option>
                        @endforeach
                    </select>
                    <small class="form-hint">{{ __('Opening hours and offer times use this timezone.') }}</small>
                    @error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save details') }}</button></div>
        </form>
    </div>
    <div class="col-lg-5">
        <form method="POST" action="{{ route('tenant.settings.social', $tenant) }}" class="card" novalidate>
            @csrf @method('PUT')
            <div class="card-header"><h2 class="card-title">{{ __('Social links') }}</h2></div>
            <div class="card-body">
                @error('social')<div class="alert alert-danger">{{ $message }}</div>@enderror
                @foreach ($platforms as $platform)
                    <div class="mb-3">
                        <label class="form-label" for="social_{{ $platform->value }}">{{ $platform->label() }}</label>
                        <input id="social_{{ $platform->value }}" type="url" name="social[{{ $platform->value }}]" value="{{ old('social.'.$platform->value, $links[$platform->value] ?? '') }}" maxlength="255" class="form-control @error('social.'.$platform->value) is-invalid @enderror" placeholder="{{ $platform->example() }}">
                        @error('social.'.$platform->value)<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                <small class="form-hint">{{ __('Leave a field empty to remove it. Only https links on the network itself are accepted.') }}</small>
            </div>
            <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save links') }}</button></div>
        </form>
    </div>
</div>
@endsection
