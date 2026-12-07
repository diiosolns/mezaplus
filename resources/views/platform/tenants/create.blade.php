@extends('layouts.platform')
@section('title', __('New restaurant'))
@section('content')
<div class="row">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('platform.tenants.store') }}" class="card" novalidate>
            @csrf
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ __('Restaurant details') }}</h2>
                    <p class="card-subtitle">{{ __('Restaurants created here are active immediately. If the owner email is new, an account is created and the owner is emailed a link to set a password.') }}</p>
                </div>
            </div>
            <div class="card-body" x-data="{ name: @js(old('restaurant_name', '')), slug: @js(old('slug', '')), touched: @js(old('slug') !== null) }">
                <div class="mb-3">
                    <label class="form-label required" for="restaurant_name">{{ __('Restaurant name') }}</label>
                    <input id="restaurant_name" name="restaurant_name" x-model="name" @input="if (!touched) slug = window.mezaplusSlugify(name)" class="form-control @error('restaurant_name') is-invalid @enderror" maxlength="150" required>
                    @error('restaurant_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                @include('onboarding.partials.slug-field')
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="business_type">{{ __('Business type') }}</label>
                        <select id="business_type" name="business_type" class="form-select @error('business_type') is-invalid @enderror">
                            @foreach ($businessTypes as $type)
                                <option value="{{ $type }}" @selected(old('business_type', 'restaurant') === $type)>{{ __(\Illuminate\Support\Str::headline($type)) }}</option>
                            @endforeach
                        </select>
                        @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="locale">{{ __('Default language') }}</label>
                        <select id="locale" name="locale" class="form-select @error('locale') is-invalid @enderror">
                            @foreach ($locales as $code => $label)
                                <option value="{{ $code }}" @selected(old('locale', 'en') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('locale')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <h3 class="mt-2">{{ __('Subscription') }}</h3>
                <div class="row">
                    <div class="col-md-6">@include('partials.billing.plan-select', ['hint' => __('Hidden plans are also offered here.')])</div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="subscription_start">{{ __('Start as') }}</label>
                        <select id="subscription_start" name="subscription_start" class="form-select @error('subscription_start') is-invalid @enderror">
                            <option value="trial" @selected(old('subscription_start', 'trial') === 'trial')>{{ __('Free trial') }}</option>
                            <option value="paid" @selected(old('subscription_start') === 'paid')>{{ __('Active, with the first invoice issued now') }}</option>
                        </select>
                        @error('subscription_start')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <h3 class="mt-2">{{ __('Owner') }}</h3>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="owner_email">{{ __('Owner email') }}</label>
                        <input id="owner_email" type="email" name="owner_email" value="{{ old('owner_email') }}" class="form-control @error('owner_email') is-invalid @enderror" maxlength="191" required>
                        @error('owner_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="owner_name">{{ __('Owner name') }}</label>
                        <input id="owner_name" name="owner_name" value="{{ old('owner_name') }}" class="form-control @error('owner_name') is-invalid @enderror" maxlength="120">
                        <small class="form-hint">{{ __('Required only when the owner does not have an account yet.') }}</small>
                        @error('owner_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('platform.tenants.index') }}" class="btn btn-link">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Create restaurant') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
