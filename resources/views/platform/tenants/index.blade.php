@extends('layouts.platform')
@section('title', __('Restaurants'))
@section('content')
@can('platform.tenants.create')
    <div class="d-flex justify-content-end mb-3">
        <a href="{{ route('platform.tenants.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('New restaurant') }}</a>
    </div>
@endcan
<livewire:platform.tenant-table />
@endsection
