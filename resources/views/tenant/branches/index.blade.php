@extends('layouts.tenant')
@section('title', __('Branches'))
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-secondary">@if ($limited){{ __('Showing the branches you have access to.') }}@endif</div>
    @if ($canCreate)
        <a href="{{ route('tenant.branches.create', $tenant) }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('New branch') }}</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Branch') }}</th>
                    <th>{{ __('Address') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-end">{{ __('Tables') }}</th>
                    <th class="text-end">{{ __('Assigned employees') }}</th>
                    <th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($branches as $branch)
                    <tr>
                        <td>{{ $branch->name }}
                            @if ($branch->is_primary)<span class="badge bg-primary-lt ms-1">{{ __('Primary') }}</span>@endif
                            <div class="text-secondary small"><code>{{ $branch->slug }}</code></div></td>
                        <td class="text-secondary">{{ $branch->address ?? '—' }}</td>
                        <td><span class="badge {{ $branch->status->badgeClass() }}">{{ $branch->status->label() }}</span></td>
                        <td class="text-end">{{ $branch->tables_count }}</td>
                        <td class="text-end">{{ $branch->memberships_count }}</td>
                        <td class="text-nowrap">
                            <a href="{{ route('tenant.branches.tables.index', ['tenant' => $tenant, 'branch' => $branch]) }}" class="btn btn-sm btn-outline-secondary">{{ __('Tables') }}</a>
                            @can('update', $branch)
                                <a href="{{ route('tenant.branches.hours.edit', ['tenant' => $tenant, 'branch' => $branch]) }}" class="btn btn-sm btn-outline-secondary">{{ __('Hours') }}</a>
                                <a href="{{ route('tenant.branches.edit', ['tenant' => $tenant, 'branch' => $branch]) }}" class="btn btn-sm btn-outline-primary">{{ __('Edit') }}</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('You do not have access to any branch.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
