@extends('layouts.marketing')
@section('title', __('Sign in'))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-4">{{ __('Sign in to your account') }}</h1>
            @include('partials.flash')
            <form method="POST" action="{{ route('login.store') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="email">{{ __('Email address') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autocomplete="username" required autofocus>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-2">
                    <label class="form-label" for="password">
                        {{ __('Password') }}
                        <span class="form-label-description"><a href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a></span>
                    </label>
                    <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="current-password" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-2">
                    <label class="form-check">
                        <input type="checkbox" class="form-check-input" name="remember" value="1" @checked(old('remember'))>
                        <span class="form-check-label">{{ __('Remember me on this device') }}</span>
                    </label>
                </div>
                <div class="form-footer">
                    <button type="submit" class="btn btn-primary w-100">{{ __('Sign in') }}</button>
                </div>
            </form>
        </div>
    </div>
    <p class="text-center text-secondary mt-3">{{ __('New restaurant?') }}
        @if (config('tenancy.registration.enabled'))
            <a href="{{ route('register') }}">{{ __('Register your restaurant') }}</a>
        @else
            <a href="{{ route('marketing.contact') }}">{{ __('Talk to us') }}</a>
        @endif
    </p>
</div>
@endsection
