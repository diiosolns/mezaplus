@extends('layouts.marketing')
@section('title', __('Register your restaurant'))
@section('content')
<div class="container container-narrow py-5">
    <div class="text-center mb-4">
        <h1 class="h1">{{ __('Register your restaurant') }}</h1>
        <p class="text-secondary">
            {{ __('Create your restaurant workspace. We set up your first branch and a draft menu for you.') }}
            @if ($requiresApproval)
                {{ __('The MezaPlus team reviews new restaurants before they go live; you can start preparing yours straight away.') }}
            @endif
        </p>
    </div>
    <form method="POST" action="{{ route('register.store') }}" class="card card-md" novalidate
          x-data="{ name: @js(old('restaurant_name', '')), slug: @js(old('slug', '')), touched: @js(old('slug') !== null) }">
        @csrf
        <div class="card-body">
            @auth
                <div class="alert alert-info" role="status">
                    {{ __('You are signed in as :email. The new restaurant will be added to this account.', ['email' => auth()->user()->email]) }}
                </div>
            @else
                <h2 class="card-title">{{ __('Your account') }}</h2>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="owner_name">{{ __('Your name') }}</label>
                        <input id="owner_name" name="owner_name" value="{{ old('owner_name') }}" class="form-control @error('owner_name') is-invalid @enderror" autocomplete="name" maxlength="120" required>
                        @error('owner_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="owner_phone">{{ __('Phone number') }}</label>
                        <input id="owner_phone" type="tel" name="owner_phone" value="{{ old('owner_phone') }}" class="form-control @error('owner_phone') is-invalid @enderror" autocomplete="tel" placeholder="+255…" maxlength="20">
                        @error('owner_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label required" for="owner_email">{{ __('Email address') }}</label>
                    <input id="owner_email" type="email" name="owner_email" value="{{ old('owner_email') }}" class="form-control @error('owner_email') is-invalid @enderror" autocomplete="email" maxlength="191" required>
                    @error('owner_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="password">{{ __('Password') }}</label>
                        <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="form-hint">{{ __('At least 10 characters, with letters and numbers.') }}</small>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="password_confirmation">{{ __('Confirm password') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
                    </div>
                </div>
                <hr>
            @endauth

            <h2 class="card-title">{{ __('Your restaurant') }}</h2>
            <div class="mb-3">
                <label class="form-label required" for="restaurant_name">{{ __('Restaurant name') }}</label>
                <input id="restaurant_name" name="restaurant_name" x-model="name" @input="if (!touched) slug = window.mezaplusSlugify(name)" class="form-control @error('restaurant_name') is-invalid @enderror" maxlength="150" required>
                @error('restaurant_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @include('onboarding.partials.slug-field')
            <div class="mb-3">
                <label class="form-label required" for="business_type">{{ __('Business type') }}</label>
                <select id="business_type" name="business_type" class="form-select @error('business_type') is-invalid @enderror">
                    @foreach ($businessTypes as $type)
                        <option value="{{ $type }}" @selected(old('business_type', 'restaurant') === $type)>{{ __(\Illuminate\Support\Str::headline($type)) }}</option>
                    @endforeach
                </select>
                @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            @include('partials.billing.plan-select')
            <div class="d-none" aria-hidden="true">
                <label for="website">{{ __('Leave this field empty') }}</label>
                <input id="website" name="website" tabindex="-1" autocomplete="off">
            </div>
            <div class="mb-3">
                <label class="form-check">
                    <input type="checkbox" name="accept_terms" value="1" class="form-check-input @error('accept_terms') is-invalid @enderror" @checked(old('accept_terms'))>
                    <span class="form-check-label">{{ __('I confirm I am authorised to register this business and agree to be contacted about my registration.') }}</span>
                </label>
                @error('accept_terms')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <p class="text-secondary small mb-0">{{ __('Plans and billing come later: your restaurant starts on a trial and you will choose a plan before any charge.') }}</p>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary w-100">{{ __('Register restaurant') }}</button>
        </div>
    </form>
    @guest
        <p class="text-center text-secondary mt-3">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
    @endguest
</div>
@endsection
