@extends('layouts.marketing')
@section('title', __('Verify your email'))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-3">{{ __('Verify your email') }}</h1>
            <p class="text-secondary">{{ __('Please confirm your email address by opening the link we emailed to you. If you did not receive it, we can send another.') }}</p>
            @if (session('status') === 'verification-link-sent')
                <div class="alert alert-success" role="status">{{ __('A new verification link has been sent to your email address.') }}</div>
            @endif
            <div class="d-flex flex-wrap gap-2 justify-content-between mt-4">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">{{ __('Resend verification email') }}</button>
                </form>
                <a href="{{ route('account.profile') }}" class="btn btn-outline-secondary">{{ __('Change email address') }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-link">{{ __('Sign out') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
