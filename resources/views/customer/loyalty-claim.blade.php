@extends('layouts.portal')
@section('title', __('Your reward'))
@section('content')
<h1 class="mb-1">{{ __('Your reward') }}</h1>
<p class="text-secondary mb-3">{{ $claim->reward->name }}</p>

<div class="card mb-3 text-center">
    <div class="card-body">
        <p class="h3 mb-2">{{ $claim->reward->valueSummary() }}</p>
        @if ($usable && $code)
            <p class="small text-secondary mb-1">{{ __('Reward code') }}</p>
            <p class="display-6 fw-bold font-monospace mb-2" style="letter-spacing: .08em">{{ \App\Services\Loyalty\RewardCode::display($code) }}</p>
            <p class="mb-0"><span class="badge {{ $claim->status->badgeClass() }}">{{ $claim->status->label() }}</span></p>
            <p class="small text-secondary mt-2 mb-0">{{ __('Valid until :date', ['date' => $claim->expires_at->setTimezone($tenant->timezone)->translatedFormat('j M Y, H:i')]) }}</p>
        @else
            <p class="mb-0"><span class="badge {{ $claim->status->badgeClass() }}">{{ $claim->status->value === 'issued' ? \App\Enums\Loyalty\ClaimStatus::Expired->label() : $claim->status->label() }}</span></p>
            <p class="small text-secondary mt-2 mb-0">{{ $claim->status->value === 'redeemed' ? __('This reward has been used. Thank you!') : __('This reward can no longer be used. Unused rewards give your balance back.') }}</p>
        @endif
    </div>
</div>
@if ($usable && $code)
    <p class="small">{{ __('Show this code to the cashier. Keep it private: anyone with the code can use it once.') }}</p>
@endif
<a href="{{ route('customer.loyalty.account', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-outline-secondary w-100 mt-2">{{ __('My loyalty') }}</a>
@endsection
