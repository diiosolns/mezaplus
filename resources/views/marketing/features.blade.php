@extends('layouts.marketing')
@section('title', __('Features'))
@section('content')
<div class="container-xl py-5">
    <h1 class="h1">{{ __('Features') }}</h1>
    <div class="alert alert-info" role="note">
        {{ __('MezaPlus is under active development and is being prepared for a pilot. The capabilities below are planned and are released in stages; none are available to restaurants yet.') }}
    </div>
    <div class="row row-cards">
        @foreach ([
            ['ti-book', __('Digital menus'), __('Multiple menus, categories, items with photos, variants, modifiers, dietary tags and branch-specific prices.')],
            ['ti-qrcode', __('Permanent QR codes'), __('Restaurant, branch and table QR codes that never need reprinting when your menu changes.')],
            ['ti-discount', __('Offers and coupons'), __('Discounts, free items, happy hours and welcome offers with limits and staff-verified redemption.')],
            ['ti-award', __('Customer loyalty'), __('Points or visit stamps per restaurant, rewards and a tamper-resistant ledger.')],
            ['ti-users', __('Team and branches'), __('Invite employees, assign roles and restrict access to specific branches.')],
            ['ti-chart-bar', __('Insights'), __('Scans, menu views, offer performance, repeat visits and customer feedback.')],
        ] as [$icon, $heading, $text])
            <div class="col-md-6 col-lg-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="avatar bg-primary-lt"><i class="ti {{ $icon }} fs-2" aria-hidden="true"></i></span>
                            <span class="badge bg-azure-lt">{{ __('Coming soon') }}</span>
                        </div>
                        <h2 class="h3">{{ $heading }}</h2>
                        <p class="text-secondary mb-0">{{ $text }}</p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="text-secondary mt-4">{{ __('MezaPlus does not handle table ordering, kitchen workflows, payments for your customers, POS, inventory or reservations.') }}</p>
</div>
@endsection
