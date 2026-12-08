@extends('layouts.portal')
@section('title', __('Offers'))
@section('content')
<div class="d-flex align-items-center gap-2 mb-2">
    <h1 class="me-auto mb-0">{{ __('Offers') }}</h1>
    <a href="{{ route('customer.vouchers', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-ticket me-1" aria-hidden="true"></i>{{ __('My vouchers') }}</a>
</div>
@if ($branch)<p class="small text-secondary"><i class="ti ti-map-pin" aria-hidden="true"></i> {{ $branch->name }}</p>@endif
@forelse ($offers as $offer)
    @include('customer._offer-card', ['offer' => $offer, 'eligibility' => $claimable[$offer->id] ?? null])
@empty
    <div class="text-center py-4">
        <p class="text-secondary">{{ __('There are no offers right now.') }}</p>
        <a href="{{ route('customer.menus', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-brand">{{ __('See the menu') }}</a>
    </div>
@endforelse
@endsection
