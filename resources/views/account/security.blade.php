@extends('layouts.tenant')
@section('title', __('Security'))
@section('content')
@include('partials.flash')
<div class="row row-cards">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Two-step sign-in') }}</h2></div>
            <div class="card-body">
                <p class="text-secondary">{{ __('After your password, MezaPlus asks for a 6-digit code from an authenticator app on your phone (for example Google Authenticator, Microsoft Authenticator or Aegis). Someone who learns your password still cannot sign in.') }}</p>

                @if ($recoveryCodes)
                    <div class="alert alert-warning" role="alert">
                        <h3 class="alert-title">{{ __('Save your recovery codes now') }}</h3>
                        <p>{{ __('Each code works once if you lose your phone. They are shown only this time; keep them somewhere safe, away from your phone.') }}</p>
                        <ul class="list-unstyled font-monospace mb-0 row" aria-label="{{ __('Recovery codes') }}">
                            @foreach ($recoveryCodes as $code)
                                <li class="col-6">{{ $code }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($enabled)
                    <p><span class="badge bg-green-lt">{{ __('On') }}</span>
                        {{ trans_choice(':count recovery code left|:count recovery codes left', $remaining, ['count' => $remaining]) }}</p>
                    @if ($remaining <= 3)
                        <div class="alert alert-info" role="alert">{{ __('Few recovery codes are left. Create new ones.') }}</div>
                    @endif
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('account.security.two-factor.recovery-codes') }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary">{{ __('Create new recovery codes') }}</button>
                        </form>
                        @unless ($required)
                            <form method="POST" action="{{ route('account.security.two-factor.disable') }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger">{{ __('Turn off') }}</button>
                            </form>
                        @endunless
                    </div>
                    @if ($required)
                        <p class="text-secondary mt-2 mb-0">{{ __('Two-step sign-in is required for platform accounts and cannot be turned off.') }}</p>
                    @endif
                @elseif ($setupQr)
                    <ol>
                        <li>{{ __('Open your authenticator app and add an account by scanning this code.') }}</li>
                        <li>{{ __('Enter the 6-digit code the app shows.') }}</li>
                    </ol>
                    <div class="mb-3">{!! $setupQr !!}</div>
                    <p class="text-secondary">{{ __('Cannot scan? Enter this key in the app:') }} <code class="user-select-all">{{ $setupSecret }}</code></p>
                    <form method="POST" action="{{ route('account.security.two-factor.confirm') }}" class="mb-2" novalidate>
                        @csrf
                        <label class="form-label" for="code">{{ __('Code from the app') }}</label>
                        <div class="input-group">
                            <input id="code" name="code" class="form-control @error('code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required>
                            <button type="submit" class="btn btn-primary">{{ __('Turn on') }}</button>
                        </div>
                        @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </form>
                    <form method="POST" action="{{ route('account.security.two-factor.cancel') }}">
                        @csrf
                        <button type="submit" class="btn btn-link px-0">{{ __('Cancel') }}</button>
                    </form>
                @else
                    <p><span class="badge bg-secondary-lt">{{ __('Off') }}</span>
                        @if ($required) <span class="text-danger">{{ __('Required for your account.') }}</span> @endif</p>
                    <form method="POST" action="{{ route('account.security.two-factor.start') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">{{ __('Set up two-step sign-in') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
