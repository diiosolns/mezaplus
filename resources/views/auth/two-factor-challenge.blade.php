@extends('layouts.marketing')
@section('title', __('Two-step sign-in'))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-3">{{ __('Two-step sign-in') }}</h1>
            <p class="text-secondary">{{ __('Enter the 6-digit code from your authenticator app. If you no longer have your phone, enter one of your recovery codes.') }}</p>
            @include('partials.flash')
            <form method="POST" action="{{ route('two-factor.challenge.store') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="code">{{ __('Code') }}</label>
                    <input id="code" name="code" class="form-control @error('code') is-invalid @enderror" inputmode="text" autocomplete="one-time-code" maxlength="20" required autofocus>
                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary w-100">{{ __('Continue') }}</button>
            </form>
        </div>
    </div>
    <p class="text-center text-secondary mt-3"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
</div>
@endsection
