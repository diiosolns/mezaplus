@extends('layouts.portal')
@section('title', __('My vouchers'))
@section('content')
<h1>{{ __('My vouchers') }}</h1>
@if ($signedIn ?? null)
    <p class="small text-secondary">{{ __('Vouchers claimed on this phone or browser and with your account.') }}</p>
@else
    <p class="small text-secondary">{{ __('Vouchers claimed on this phone or browser. Clearing your browser data removes this list.') }} <a href="{{ route('customer.account', ['restaurant' => $tenant->slug, 'return' => 'vouchers'] + $query) }}">{{ __('Sign in to keep them with your account.') }}</a></p>
@endif
@forelse ($held as $entry)
    <a href="{{ route('customer.voucher', ['restaurant' => $tenant->slug, 'voucher' => $entry['coupon']->public_id] + ($entry['token'] !== null ? ['t' => $entry['token']] : [])) }}" class="card card-link mb-2 text-reset text-decoration-none" rel="nofollow">
        <div class="card-body d-flex align-items-center gap-2">
            <div class="me-auto">
                <div class="fw-bold">{{ $entry['coupon']->campaign->title }}</div>
                <div class="small text-secondary">{{ __('Valid until :date', ['date' => $entry['coupon']->expires_at->setTimezone($tenant->timezone)->translatedFormat('j M Y, H:i')]) }}</div>
            </div>
            <span class="badge {{ $entry['status']->badgeClass() }}">{{ $entry['status']->label() }}</span>
        </div>
    </a>
@empty
    <div class="text-center py-4">
        <p class="text-secondary">{{ __('You have no vouchers yet.') }}</p>
        <a href="{{ route('customer.offers', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-brand">{{ __('See offers') }}</a>
    </div>
@endforelse
@endsection
