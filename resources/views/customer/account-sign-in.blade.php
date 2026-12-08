@extends('layouts.portal')
@section('title', __('Sign in'))
@section('content')
<h1 class="mb-1">{{ __('My account') }}</h1>
<p class="text-secondary">{{ __('Sign in or create an account with a one-time code. You need an account only for offers for verified customers, personal offers and visits.') }}</p>

@if ($notice)
    <div class="alert alert-success" role="status">{{ $notice }}</div>
@endif
@if ($error)
    <div class="alert alert-warning" role="alert">{{ $error }}</div>
@endif

@if (! $menuVisible)
    <div class="alert alert-secondary" role="status">{{ __('Signing in is not available at the moment.') }}</div>
@elseif ($channels === [])
    <div class="alert alert-secondary" role="status">{{ __('Signing in is not available at this restaurant yet.') }}</div>
@else
    <form method="post" action="{{ route('customer.verify.request', ['restaurant' => $tenant->slug] + $query) }}" novalidate>
        <input type="hidden" name="form_token" value="{{ $requestToken }}">
        @isset($returnTo['return'])<input type="hidden" name="return" value="{{ $returnTo['return'] }}">@endisset
        @if (count($channels) > 1)
            <fieldset class="mb-3">
                <legend class="form-label">{{ __('Send the code by') }}</legend>
                <div class="form-selectgroup w-100">
                    @foreach ($channels as $option)
                        <label class="form-selectgroup-item flex-fill">
                            <input type="radio" name="channel" value="{{ $option->value }}" class="form-selectgroup-input" @checked($option === $channel)>
                            <span class="form-selectgroup-label">{{ $option->label() }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @else
            <input type="hidden" name="channel" value="{{ $channel->value }}">
        @endif
        <div class="mb-3">
            @if (count($channels) > 1)
                <label class="form-label required" for="c-address">{{ __('Phone number or email address') }}</label>
                <input id="c-address" name="address" value="{{ $address }}" class="form-control @if ($errorField === 'address') is-invalid @endif" autocomplete="username" maxlength="254" required>
            @elseif ($channel === \App\Enums\Customer\VerificationChannel::Sms)
                <label class="form-label required" for="c-address">{{ __('Mobile number') }}</label>
                <input id="c-address" name="address" value="{{ $address }}" type="tel" inputmode="tel" class="form-control @if ($errorField === 'address') is-invalid @endif" autocomplete="tel" placeholder="0712 345 678" maxlength="30" required>
            @else
                <label class="form-label required" for="c-address">{{ __('Email address') }}</label>
                <input id="c-address" name="address" value="{{ $address }}" type="email" inputmode="email" class="form-control @if ($errorField === 'address') is-invalid @endif" autocomplete="email" maxlength="254" required>
            @endif
        </div>
        <button type="submit" class="btn btn-brand btn-lg w-100"><i class="ti ti-send me-1" aria-hidden="true"></i>{{ __('Send me a code') }}</button>
    </form>
    <p class="small text-secondary mt-2">{{ __('The code expires after a few minutes. Never share it: the restaurant will never ask you for it.') }}</p>
@endif

@include('customer._privacy')
@endsection
