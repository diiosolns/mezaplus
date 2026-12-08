@extends('layouts.platform')
@section('title', __('Platform analytics'))
@section('content')
@php $m = \App\Support\Analytics\MetricCatalog::class; @endphp
<div class="row row-cards mb-3">
    @include('tenant.reports._tile', ['label' => __('Contracted monthly value'), 'value' => \App\Support\Money::format($contracted), 'definition' => __('Monthly price of active and grace subscriptions (trials excluded). What restaurants agreed to pay, not money received.')])
    @include('tenant.reports._tile', ['label' => __('Confirmed payments this month'), 'value' => \App\Support\Money::format($payments['amount']), 'hint' => trans_choice(':count payment|:count payments', $payments['count'])])
    @include('tenant.reports._tile', ['label' => __('Active restaurants'), 'value' => number_format($activity['active']), 'hint' => __(':count with scans in the last 30 days', ['count' => number_format($activity['with_scans'])])])
    @include('tenant.reports._tile', ['label' => __('QR scans (30 days)'), 'value' => number_format($usage[$m::SCANS])])
</div>
<div class="row row-cards mb-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Restaurants by status') }}</h2></div>
            <table class="table card-table">
                @foreach (\App\Enums\Tenancy\TenantStatus::cases() as $status)
                    <tr><td><span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span></td><td class="text-end">{{ number_format($tenants[$status->value] ?? 0) }}</td></tr>
                @endforeach
            </table>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Subscriptions by plan and status') }}</h2></div>
            <table class="table card-table">
                @forelse ($subscriptions as $row)
                    <tr><td>{{ $row['plan'] }}</td><td>{{ __(ucfirst($row['status'])) }}</td><td class="text-end">{{ number_format($row['count']) }}</td></tr>
                @empty
                    <tr><td class="text-secondary">{{ __('No subscriptions yet.') }}</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Usage, last 30 days') }}</h2></div>
            <table class="table card-table">
                @foreach ($usage as $code => $value)
                    <tr><td>{{ __($m::get($code)['label']) }}</td><td class="text-end">{{ number_format($value) }}</td></tr>
                @endforeach
            </table>
        </div>
    </div>
</div>
<div class="card">
    <div class="card-body">
        @include('tenant.reports._chart', ['series' => array_map(fn ($d) => $d[$m::SCANS], $daily), 'label' => __('QR scans per day, all restaurants')])
    </div>
</div>
<p class="small text-secondary mt-2">{{ __('Usage comes from the daily figures of every restaurant. No customer data is shown here.') }}</p>
@endsection
