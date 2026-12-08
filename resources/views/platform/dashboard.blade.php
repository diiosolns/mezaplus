@extends('layouts.platform')
@section('title', __('Dashboard'))
@section('content')
@if ($metrics)
    <div class="row row-cards mb-3">
        @include('tenant.reports._tile', ['label' => __('Active restaurants'), 'value' => number_format($metrics['tenants']['active'] ?? 0), 'hint' => __(':count pending approval', ['count' => number_format($metrics['tenants']['pending'] ?? 0)])])
        @include('tenant.reports._tile', ['label' => __('Contracted monthly value'), 'value' => \App\Support\Money::format($metrics['contracted']), 'definition' => __('Monthly price of active and grace subscriptions (trials excluded). What restaurants agreed to pay, not money received.')])
        @include('tenant.reports._tile', ['label' => __('Confirmed payments this month'), 'value' => \App\Support\Money::format($metrics['payments']['amount'])])
        @include('tenant.reports._tile', ['label' => __('Restaurants with scans (30 days)'), 'value' => number_format($metrics['activity']['with_scans'])])
    </div>
@endif
<div class="row row-cards">
    <div class="col-md-6 col-xl-4">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ __('Public contact details') }}</h2>
                <p class="mb-1"><i class="ti ti-phone me-1" aria-hidden="true"></i>{{ $contact->phoneDisplay() }}</p>
                <p class="mb-3"><i class="ti ti-mail me-1" aria-hidden="true"></i>{{ $contact->email }}</p>
                @can('platform.settings.manage')
                    <a href="{{ route('platform.settings.index') }}" class="btn btn-outline-primary">{{ __('Edit') }}</a>
                @endcan
            </div>
        </div>
    </div>
</div>
@endsection
