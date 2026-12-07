@extends('layouts.tenant')
@section('title', $role ? __('Edit role') : __('New role'))
@section('content')
<form method="POST" action="{{ $role ? route('tenant.roles.update', ['tenant' => $tenant, 'role' => $role]) : route('tenant.roles.store', $tenant) }}" novalidate>
    @csrf
    @if ($role) @method('PUT') @endif
    <div class="card mb-3">
        <div class="card-body row">
            <div class="col-md-5 mb-3">
                <label class="form-label required" for="name">{{ __('Role name') }}</label>
                <input id="name" name="name" value="{{ old('name', $name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="100" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-7 mb-3">
                <label class="form-label" for="description">{{ __('Description') }}</label>
                <input id="description" name="description" value="{{ old('description', $description) }}" class="form-control @error('description') is-invalid @enderror" maxlength="255">
                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <p class="text-secondary mb-0">{{ __('You can only include permissions you hold yourself. Billing permissions are reserved for the owner.') }}</p>
            @error('permissions')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('permissions.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
    </div>
    @include('tenant.roles.partials.permission-grid', ['editable' => $held, 'granted' => (array) old('permissions', $granted)])
    <div class="d-flex justify-content-between mt-3">
        <a href="{{ route('tenant.roles.index', $tenant) }}" class="btn btn-link">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary">{{ $role ? __('Save role') : __('Create role') }}</button>
    </div>
</form>
@endsection
