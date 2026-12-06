@extends('layouts.marketing')
@section('title', __('Confirm password'))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-3">{{ __('Confirm password') }}</h1>
            <p class="text-secondary">{{ __('This is a secure area. Please confirm your password to continue.') }}</p>
            <form method="POST" action="{{ route('password.confirm.store') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="password">{{ __('Password') }}</label>
                    <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="current-password" required autofocus>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary w-100">{{ __('Confirm') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
