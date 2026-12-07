@extends('layouts.marketing')
@section('title', __('Join :restaurant', ['restaurant' => $tenant->name]))
@section('content')
<div class="container container-tight py-5">
    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-2">{{ __('Join :restaurant', ['restaurant' => $tenant->name]) }}</h1>
            <p class="text-center text-secondary mb-4">
                {{ __(':inviter invited :email to join the team.', ['inviter' => $invitation->inviter?->name ?? __('The restaurant'), 'email' => $invitation->email]) }}
            </p>
            @include('partials.flash')

            @if ($user)
                @if (strtolower($user->email) === strtolower($invitation->email))
                    <form method="POST" action="{{ route('invitations.accept', ['token' => $token]) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary w-100">{{ __('Accept invitation') }}</button>
                    </form>
                @else
                    <div class="alert alert-warning" role="alert">
                        {{ __('You are signed in as :current, but this invitation is for :invited. Sign out and sign in with the invited account.', ['current' => $user->email, 'invited' => $invitation->email]) }}
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary w-100">{{ __('Sign out') }}</button>
                    </form>
                @endif
            @elseif ($accountExists)
                <p class="text-secondary">{{ __('You already have a MezaPlus account with this email. Sign in to accept.') }}</p>
                <a href="{{ route('login') }}" class="btn btn-primary w-100">{{ __('Sign in to accept') }}</a>
            @else
                <p class="text-secondary">{{ __('Create your MezaPlus account to accept. Your email address is confirmed by this invitation.') }}</p>
                <form method="POST" action="{{ route('invitations.register', ['token' => $token]) }}" novalidate>
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="invite-email">{{ __('Email address') }}</label>
                        <input id="invite-email" type="email" value="{{ $invitation->email }}" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label required" for="name">{{ __('Full name') }}</label>
                        <input id="name" name="name" value="{{ old('name', $invitation->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="120" autocomplete="name" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label required" for="password">{{ __('Password') }}</label>
                        <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
                        <small class="form-hint">{{ __('At least 10 characters with letters and numbers.') }}</small>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label required" for="password_confirmation">{{ __('Confirm password') }}</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-check">
                            <input type="checkbox" class="form-check-input @error('accept_terms') is-invalid @enderror" name="accept_terms" value="1" @checked(old('accept_terms'))>
                            <span class="form-check-label">{{ __('I agree to the MezaPlus terms and privacy notice.') }}</span>
                            @error('accept_terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">{{ __('Create account and join') }}</button>
                </form>
            @endif
        </div>
    </div>
    <p class="text-center text-secondary small mt-3">{{ __('This invitation expires on :date.', ['date' => \App\Support\DisplayTime::format($invitation->expires_at)]) }}</p>
</div>
@endsection
