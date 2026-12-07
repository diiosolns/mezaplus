@extends('layouts.tenant')
@section('title', __('Roles'))
@section('content')
<div class="d-flex justify-content-end mb-3">
    @if ($canManage)
        <a href="{{ route('tenant.roles.create', $tenant) }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('New role') }}</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Role') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th class="text-end">{{ __('Permissions') }}</th>
                    <th class="text-end">{{ __('Members') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr>
                        <td><a href="{{ route('tenant.roles.show', ['tenant' => $tenant, 'role' => $role]) }}">{{ __($role->name) }}</a>
                            @if ($role->description)<div class="text-secondary small">{{ $role->description }}</div>@endif</td>
                        <td>@if ($role->is_system)<span class="badge bg-secondary-lt">{{ __('System') }}</span>@else<span class="badge bg-azure-lt">{{ __('Custom') }}</span>@endif</td>
                        <td class="text-end">{{ $role->permissions_count }}</td>
                        <td class="text-end">{{ $usage[$role->id] ?? 0 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
