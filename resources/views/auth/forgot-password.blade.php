@extends('layouts.marketing')
@section('title', __('Forgot password'))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-3">{{ __('Forgot password') }}</h1>
            <p class="text-secondary mb-4">{{ __('Enter your email address and we will send you a link to reset your password.') }}</p>
            @include('partials.flash')
            <form method="POST" action="{{ route('password.email') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="email">{{ __('Email address') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autocomplete="username" required autofocus>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-footer">
                    <button type="submit" class="btn btn-primary w-100">{{ __('Email password reset link') }}</button>
                </div>
            </form>
        </div>
    </div>
    <p class="text-center text-secondary mt-3"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
</div>
@endsection
