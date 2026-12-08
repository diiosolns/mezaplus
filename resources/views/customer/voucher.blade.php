@extends('layouts.portal')
@section('title', __('Your voucher'))
@section('content')
<h1 class="mb-1">{{ __('Your voucher') }}</h1>
<p class="text-secondary mb-3">{{ $campaign->title }}</p>

<div class="card mb-3 text-center">
    <div class="card-body">
        <p class="h3 mb-2">{{ \App\Support\Campaign\OfferText::reward($campaign) }}</p>
        @if ($code)
            <p class="small text-secondary mb-1">{{ __('Voucher code') }}</p>
            <p class="display-6 fw-bold font-monospace mb-2" style="letter-spacing: .08em">{{ $code }}</p>
            <p class="mb-0"><span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span></p>
            <p class="small text-secondary mt-2 mb-0">{{ __('Valid until :date', ['date' => $coupon->expires_at->setTimezone($tenant->timezone)->translatedFormat('j M Y, H:i')]) }}</p>
        @else
            <p class="mb-0"><span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span></p>
            <p class="small text-secondary mt-2 mb-0">{{ $status === \App\Enums\Campaign\CouponStatus::Redeemed ? __('This voucher has been used. Thank you!') : __('This voucher can no longer be used.') }}</p>
        @endif
    </div>
</div>

@if ($code)
    <p class="small">{{ __('Show this code to the cashier when you pay. Keep this page private: anyone with the code can use it once.') }}</p>
@endif
<ul class="list-unstyled small text-secondary">
    @if ($schedule = \App\Support\Campaign\OfferText::schedule($campaign))<li><i class="ti ti-clock" aria-hidden="true"></i> {{ __('Only on: :times', ['times' => $schedule]) }}</li>@endif
    @foreach (\App\Support\Campaign\OfferText::conditions($campaign) as $condition)<li><i class="ti ti-check" aria-hidden="true"></i> {{ $condition }}</li>@endforeach
    @if ($campaign->branches->isNotEmpty())<li><i class="ti ti-map-pin" aria-hidden="true"></i> {{ __('At: :branches', ['branches' => $campaign->branches->pluck('name')->implode(', ')]) }}</li>@endif
</ul>
@if ($campaign->terms)
    <details class="mt-2"><summary class="fw-medium">{{ __('Terms') }}</summary><p class="small text-secondary mt-2 mb-0">{!! nl2br(e($campaign->terms)) !!}</p></details>
@endif
<a href="{{ route('customer.vouchers', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-outline-secondary w-100 mt-3">{{ __('My vouchers') }}</a>
@endsection
