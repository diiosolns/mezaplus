@extends('layouts.portal')
@section('title', __('My loyalty'))
@section('content')
<h1 class="mb-1">{{ $account->program->name }}</h1>
<p class="text-secondary">{{ __('Membership number :number', ['number' => $account->displayNumber()]) }}</p>

<div class="card mb-3 text-center">
    <div class="card-body">
        <p class="small text-secondary mb-1">{{ __('Your balance') }}</p>
        <p class="display-6 fw-bold mb-0">{{ $unit->format($available) }}</p>
        @if ($account->status->value !== 'active')<p class="small text-secondary mt-2 mb-0">{{ __('Your membership is closed. Please speak to the restaurant.') }}</p>@endif
    </div>
</div>

<h2 class="h3">{{ __('My rewards') }}</h2>
@forelse ($claims as $claim)
    <a href="{{ route('customer.loyalty.claim', ['restaurant' => $tenant->slug, 'claim' => $claim->public_id] + $query) }}" class="card card-link mb-2 text-reset text-decoration-none" rel="nofollow">
        <div class="card-body d-flex align-items-center gap-2">
            <div class="me-auto">
                <div class="fw-bold">{{ $claim->reward->name }}</div>
                <div class="small text-secondary">{{ __('Valid until :date', ['date' => $claim->expires_at->setTimezone($tenant->timezone)->translatedFormat('j M Y')]) }}</div>
            </div>
            <span class="badge {{ $claim->status->badgeClass() }}">{{ $claim->isUsable() || $claim->status->value !== 'issued' ? $claim->status->label() : \App\Enums\Loyalty\ClaimStatus::Expired->label() }}</span>
        </div>
    </a>
@empty
    <p class="small text-secondary">{{ __('No rewards yet.') }}</p>
@endforelse

<h2 class="h3 mt-3">{{ __('History') }}</h2>
<ul class="list-group mb-3">
    @forelse ($history as $tx)
        <li class="list-group-item d-flex align-items-center gap-2">
            <div class="me-auto">
                <div>{{ $tx->transaction_type->label() }}</div>
                <div class="small text-secondary">{{ $tx->occurred_at->setTimezone($tenant->timezone)->translatedFormat('j M Y') }}@if ($tx->branch) · {{ $tx->branch->name }}@endif</div>
            </div>
            <span class="fw-medium {{ $tx->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $tx->amount > 0 ? '+' : '−' }}{{ number_format(abs($tx->amount)) }}</span>
        </li>
    @empty
        <li class="list-group-item small text-secondary">{{ __('No activity yet.') }}</li>
    @endforelse
</ul>
<a href="{{ route('customer.loyalty', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-outline-secondary w-100">{{ __('See rewards') }}</a>
@endsection
