@extends('layouts.portal')
@section('title', $offer->title)
@section('content')
<nav class="mb-2"><a href="{{ route('customer.offers', ['restaurant' => $tenant->slug] + $query) }}" class="small"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('All offers') }}</a></nav>
@if ($offer->banner)
    <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $offer->banner->public_id]) }}" alt="" class="w-100 rounded object-fit-cover mb-3" style="aspect-ratio: 16 / 7" decoding="async">
@endif
<h1 class="mb-1">{{ $offer->title }}</h1>
@if ($offer->offer_type->isPersonal())
    <span class="badge bg-purple-lt mb-2"><i class="ti ti-star" aria-hidden="true"></i> {{ __('Just for you') }}</span>
@elseif ($offer->audience === \App\Enums\Campaign\CampaignAudience::Verified)
    <span class="badge bg-azure-lt mb-2"><i class="ti ti-user-check" aria-hidden="true"></i> {{ __('For verified customers') }}</span>
@endif
<p class="h3 mb-2"><i class="ti ti-gift" aria-hidden="true"></i> {{ \App\Support\Campaign\OfferText::reward($offer) }}</p>
@if ($offer->description)<p>{!! nl2br(e($offer->description)) !!}</p>@endif

<ul class="list-unstyled small text-secondary mb-3">
    @if ($offer->ends_at)<li><i class="ti ti-calendar" aria-hidden="true"></i> {{ __('Until :date', ['date' => $offer->ends_at->setTimezone($tenant->timezone)->translatedFormat('j M Y, H:i')]) }}</li>@endif
    @if ($schedule = \App\Support\Campaign\OfferText::schedule($offer))<li><i class="ti ti-clock" aria-hidden="true"></i> {{ __('Only on: :times', ['times' => $schedule]) }}</li>@endif
    @foreach (\App\Support\Campaign\OfferText::conditions($offer) as $condition)<li><i class="ti ti-check" aria-hidden="true"></i> {{ $condition }}</li>@endforeach
    <li><i class="ti ti-hourglass" aria-hidden="true"></i> {{ __('Use the voucher within :time of claiming it.', ['time' => \App\Support\Campaign\OfferText::validity($offer->voucher_validity_minutes)]) }}</li>
    @if ($offerBranches->isNotEmpty())<li><i class="ti ti-map-pin" aria-hidden="true"></i> {{ __('At: :branches', ['branches' => $offerBranches->pluck('name')->implode(', ')]) }}</li>@endif
    @if (($left = $offer->limits?->claimsLeft()) !== null && $left <= 20 && $left > 0)<li class="text-warning"><i class="ti ti-flame" aria-hidden="true"></i> {{ trans_choice('Only :count voucher left|Only :count vouchers left', $left) }}</li>@endif
</ul>

@if ($error)
    <div class="alert alert-warning" role="alert">{{ $error }}</div>
@endif

@if ($eligibility->eligible)
    <form method="post" action="{{ route('customer.offers.claim', ['restaurant' => $tenant->slug, 'campaign' => $offer->public_id] + $query) }}">
        <input type="hidden" name="claim_token" value="{{ $claimToken }}">
        <button type="submit" class="btn btn-brand btn-lg w-100"><i class="ti ti-ticket me-1" aria-hidden="true"></i>{{ __('Get my voucher') }}</button>
    </form>
    <p class="small text-secondary mt-2">{{ __('Show the voucher code to the cashier when you pay. Staff check your receipt before applying the discount.') }}</p>
@elseif ($eligibility->reason === 'identity_required')
    <div class="alert alert-info" role="status">{{ $eligibility->message }}</div>
    <a href="{{ route('customer.account', ['restaurant' => $tenant->slug, 'return' => 'offers/'.$offer->public_id] + $query) }}" class="btn btn-brand btn-lg w-100"><i class="ti ti-login me-1" aria-hidden="true"></i>{{ __('Sign in to claim') }}</a>
    <p class="small text-secondary mt-2">{{ __('We send a one-time code to your phone or email. No password, no app.') }}</p>
@elseif ($eligibility->reason === 'consent')
    <div class="alert alert-info" role="status">{{ $eligibility->message }}</div>
    <a href="{{ route('customer.account', ['restaurant' => $tenant->slug] + $query) }}#consent" class="btn btn-outline-secondary w-100">{{ __('My account') }}</a>
@else
    <div class="alert alert-secondary" role="status">{{ $eligibility->message }}</div>
@endif

@if ($offer->terms)
    <details class="mt-3">
        <summary class="fw-medium">{{ __('Terms') }}</summary>
        <p class="small text-secondary mt-2 mb-0">{!! nl2br(e($offer->terms)) !!}</p>
    </details>
@endif
@endsection
