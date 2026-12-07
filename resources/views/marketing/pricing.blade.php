@extends('layouts.marketing')
@section('title', __('Pricing'))
@section('content')
@php
    $limit = fn ($value) => $value === null ? __('Unlimited') : number_format($value);
    $yesNo = fn (bool $value) => $value
        ? '<i class="ti ti-check text-success" aria-hidden="true"></i><span class="visually-hidden">'.e(__('Included')).'</span>'
        : '<i class="ti ti-minus text-secondary" aria-hidden="true"></i><span class="visually-hidden">'.e(__('Not included')).'</span>';
@endphp
<div class="container-xl py-5">
    <h1 class="h1 text-center">{{ __('Pricing') }}</h1>
    <div class="alert alert-warning mx-auto" style="max-width: 48rem" role="note">
        <strong>{{ __('Proposed pricing.') }}</strong>
        {{ __('Prices are in TZS per month and may change before launch. Every plan starts with a free trial. Payment is by bank transfer or mobile money; online card payment is not available yet.') }}
    </div>
    <div class="row row-cards justify-content-center">
        @foreach ($plans as $plan)
            <div class="col-md-6 col-lg-4">
                <div class="card card-md h-100 @if (! empty($plan['highlight'])) border-primary @endif">
                    @if (! empty($plan['highlight']))<div class="ribbon ribbon-top ribbon-bookmark bg-primary"><i class="ti ti-star" aria-hidden="true"></i></div>@endif
                    <div class="card-body text-center d-flex flex-column">
                        <div class="text-uppercase text-secondary fw-medium">{{ $plan['name'] }}</div>
                        <div class="display-6 fw-bold my-3">{{ \App\Support\Money::format($plan['monthly_price'], 'TZS') }}</div>
                        <div class="text-secondary mb-3">{{ __('per month') }}</div>
                        <ul class="list-unstyled lh-lg text-start mx-auto">
                            <li>{{ __('Branches') }}: <strong>{{ $limit($plan['branches']) }}</strong></li>
                            <li>{{ __('Employees') }}: <strong>{{ $limit($plan['employees']) }}</strong></li>
                            <li>{{ __('Menu items') }}: <strong>{{ $limit($plan['menu_items']) }}</strong></li>
                            <li>{{ __('QR codes') }}: <strong>{{ $limit($plan['qr_codes']) }}</strong></li>
                            <li>{{ __('Active campaigns') }}: <strong>{{ $limit($plan['active_campaigns']) }}</strong></li>
                            <li>{!! $yesNo($plan['coupons']) !!} {{ __('Coupons') }}</li>
                            <li>{!! $yesNo($plan['loyalty']) !!} {{ __('Loyalty points and visits') }}</li>
                            <li>{!! $yesNo($plan['exports']) !!} {{ __('Report exports') }}</li>
                            <li>{{ __('Branding and analytics') }}: <strong>{{ $plan['branding_analytics'] === 'advanced' ? __('Advanced') : __('Basic') }}</strong></li>
                        </ul>
                        <div class="mt-auto">
                            <a href="{{ config('tenancy.registration.enabled') ? route('register') : route('marketing.contact') }}" class="btn @if (! empty($plan['highlight'])) btn-primary @else btn-outline-primary @endif w-100">{{ config('tenancy.registration.enabled') ? __('Register your restaurant') : __('Ask about the pilot') }}</a>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
