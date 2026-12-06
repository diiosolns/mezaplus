@extends('layouts.marketing')
@section('title', __('Reset password'))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-4">{{ __('Reset password') }}</h1>
            <form method="POST" action="{{ route('password.store') }}" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="mb-3">
                    <label class="form-label" for="email">{{ __('Email address') }}</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="form-control @error('email') is-invalid @enderror" autocomplete="username" required>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">{{ __('New password') }}</label>
                    <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <small class="form-hint">{{ __('At least 10 characters, including letters and numbers.') }}</small>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password_confirmation">{{ __('Confirm new password') }}</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
                </div>
                <div class="form-footer">
                    <button type="submit" class="btn btn-primary w-100">{{ __('Reset password') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
