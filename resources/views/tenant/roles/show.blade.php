@extends('layouts.tenant')
@section('title', __($role->name))
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="text-secondary">
        @if ($role->is_system)
            {{ __('System role defined by MezaPlus. It cannot be edited, but you can clone it into a custom role.') }}
        @else
            {{ $role->description ?: __('Custom role.') }}
        @endif
    </div>
    <div class="btn-list">
        @if ($canClone)
            <a href="{{ route('tenant.roles.create', ['tenant' => $tenant, 'from' => $role->public_id]) }}" class="btn btn-outline-primary">{{ __('Clone') }}</a>
        @endif
        @if ($canEdit)
            <a href="{{ route('tenant.roles.edit', ['tenant' => $tenant, 'role' => $role]) }}" class="btn btn-primary">{{ __('Edit') }}</a>
            <form method="POST" action="{{ route('tenant.roles.destroy', ['tenant' => $tenant, 'role' => $role]) }}" onsubmit="return confirm(@js(__('Delete this role?')))">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">{{ __('Delete') }}</button>
            </form>
        @endif
    </div>
</div>
@include('tenant.roles.partials.permission-grid', ['editable' => null])
@endsection
