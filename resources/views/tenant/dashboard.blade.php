@extends('layouts.tenant')
@section('title', __('Dashboard'))
@section('content')
@if ($tenant->status === \App\Enums\Tenancy\TenantStatus::Pending)
    <div class="alert alert-warning" role="status">
        <div class="d-flex">
            <i class="ti ti-hourglass me-2 fs-2" aria-hidden="true"></i>
            <div>
                <h2 class="alert-title">{{ __('Awaiting approval') }}</h2>
                <div class="text-secondary">{{ __('The MezaPlus team is reviewing your registration. You can prepare your restaurant in the meantime; customers cannot see it yet.') }}</div>
            </div>
        </div>
    </div>
@endif
@can('reports.view')
    @if ($tenant->status === \App\Enums\Tenancy\TenantStatus::Active)
        <div class="mb-3"><livewire:tenant.analytics.dashboard-metrics /></div>
    @endif
@endcan
<div class="row row-cards">
    <div class="col-lg-8">
        <livewire:tenant.setup-checklist />
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ $tenant->name }}</h2>
                <dl class="mb-0">
                    <dt>{{ __('Status') }}</dt>
                    <dd><span class="badge {{ $tenant->status->badgeClass() }}">{{ $tenant->status->label() }}</span></dd>
                    <dt>{{ __('Restaurant address') }}</dt>
                    <dd><code>{{ $tenant->slug }}</code></dd>
                    <dt>{{ __('Currency') }}</dt><dd>{{ $tenant->currency }}</dd>
                    <dt>{{ __('Time zone') }}</dt><dd>{{ $tenant->timezone }}</dd>
                </dl>
            </div>
        </div>
    </div>
</div>
@endsection
