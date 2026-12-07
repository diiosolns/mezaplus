@extends('layouts.tenant')
@section('title', __('Table :number', ['number' => $table->table_number]).' — '.$branch->name)
@section('content')
<div class="row row-cards">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('tenant.branches.tables.update', ['tenant' => $tenant, 'branch' => $branch, 'table' => $table]) }}" class="card" novalidate>
            @csrf @method('PUT')
            <div class="card-body">@include('tenant.tables._fields', ['table' => $table])</div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('tenant.branches.tables.index', ['tenant' => $tenant, 'branch' => $branch]) }}" class="btn btn-link">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('Save table') }}</button>
            </div>
        </form>
    </div>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body d-grid gap-2">
                <h2 class="card-title">{{ __('Status') }}: <span class="badge {{ $table->status->badgeClass() }}">{{ $table->status->label() }}</span></h2>
                <form method="POST" action="{{ route('tenant.branches.tables.status', ['tenant' => $tenant, 'branch' => $branch, 'table' => $table]) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="status" value="{{ $table->status->value === 'active' ? 'inactive' : 'active' }}">
                    <button type="submit" class="btn w-100 {{ $table->status->value === 'active' ? 'btn-outline-warning' : 'btn-outline-success' }}">{{ $table->status->value === 'active' ? __('Deactivate table') : __('Activate table') }}</button>
                </form>
                <form method="POST" action="{{ route('tenant.branches.tables.destroy', ['tenant' => $tenant, 'branch' => $branch, 'table' => $table]) }}" onsubmit="return confirm(@js(__('Delete this table? This cannot be undone.')))">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger w-100">{{ __('Delete table') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
