@extends('layouts.tenant')
@section('title', __('Employees'))
@section('content')
<div class="d-flex justify-content-end mb-3">
    @can('create', \App\Models\Tenancy\TenantMembership::class)
        <a href="{{ route('tenant.employees.create', $tenant) }}" class="btn btn-primary"><i class="ti ti-user-plus me-1" aria-hidden="true"></i>{{ __('Add employee') }}</a>
    @endcan
</div>
<div class="row row-cards">
    <div class="col-12"><livewire:tenant.employee-table /></div>
    <div class="col-12"><livewire:tenant.invitation-table /></div>
</div>
@endsection
