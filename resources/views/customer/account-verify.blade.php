@extends('layouts.portal')
@section('title', __('Enter your code'))
@section('content')
<h1 class="mb-1">{{ __('Enter your code') }}</h1>
<p class="text-secondary">
    {{ $channel === \App\Enums\Customer\VerificationChannel::Sms
        ? __('If :hint can receive messages, we sent it a code. It works for :minutes minutes.', ['hint' => $hint, 'minutes' => $minutes])
        : __('If :hint is a valid address, we sent it a code. It works for :minutes minutes. Check your spam folder too.', ['hint' => $hint, 'minutes' => $minutes]) }}
</p>

@if ($error)
    <div class="alert alert-warning" role="alert">{{ $error }}</div>
@endif

<form method="post" action="{{ route('customer.verify.confirm', ['restaurant' => $tenant->slug] + $query) }}" novalidate>
    <input type="hidden" name="form_token" value="{{ $confirmToken }}">
    @isset($returnTo['return'])<input type="hidden" name="return" value="{{ $returnTo['return'] }}">@endisset
    <div class="mb-3">
        <label class="form-label required" for="c-code">{{ __('Code') }}</label>
        <input id="c-code" name="code" class="form-control form-control-lg text-center font-monospace @if ($errorField === 'code') is-invalid @endif" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="{{ config('customers.verification.code_length') }}" required autofocus>
    </div>
    <div class="mb-3">
        <label class="form-label" for="c-name">{{ __('Your name (optional)') }}</label>
        <input id="c-name" name="name" value="{{ $name }}" class="form-control" maxlength="80" autocomplete="name">
    </div>
    <label class="form-check mb-2">
        <input type="checkbox" name="privacy" value="1" class="form-check-input @if ($errorField === 'privacy') is-invalid @endif" required>
        <span class="form-check-label">{{ __('I have read the privacy notice below and agree that :restaurant keeps my account details.', ['restaurant' => $tenant->name]) }}</span>
    </label>
    <label class="form-check mb-3">
        <input type="checkbox" name="marketing" value="1" class="form-check-input" @checked($marketing)>
        <span class="form-check-label">{{ __('Yes, show me personal offers (welcome, birthday, returning customer). Optional, you can turn this off any time.') }}</span>
    </label>
    <button type="submit" class="btn btn-brand btn-lg w-100">{{ __('Confirm') }}</button>
</form>

<form method="get" action="{{ route('customer.account', ['restaurant' => $tenant->slug] + $query) }}" class="mt-2">
    @isset($returnTo['return'])<input type="hidden" name="return" value="{{ $returnTo['return'] }}">@endisset
    <button type="submit" class="btn btn-link px-0">{{ __('Use another number or address, or ask for a new code') }}</button>
</form>

@include('customer._privacy')
@endsection
