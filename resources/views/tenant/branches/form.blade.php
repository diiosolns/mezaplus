@extends('layouts.tenant')
@section('title', $branch ? $branch->name : __('New branch'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-8">
        <form method="POST" action="{{ $branch ? route('tenant.branches.update', ['tenant' => $tenant, 'branch' => $branch]) : route('tenant.branches.store', $tenant) }}" class="card" novalidate>
            @csrf
            @if ($branch) @method('PUT') @endif
            <div class="card-body row">
                <div class="col-md-6 mb-3">
                    <label class="form-label required" for="name">{{ __('Branch name') }}</label>
                    <input id="name" name="name" value="{{ old('name', $branch?->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="120" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label" for="slug">{{ __('Short name') }}</label>
                    <input id="slug" name="slug" value="{{ old('slug', $branch?->slug) }}" class="form-control @error('slug') is-invalid @enderror" maxlength="60">
                    <small class="form-hint">{{ __('Lowercase letters, numbers and hyphens. Left empty, it is made from the name.') }}</small>
                    @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8 mb-3">
                    <label class="form-label" for="address">{{ __('Address') }}</label>
                    <input id="address" name="address" value="{{ old('address', $branch?->address) }}" class="form-control @error('address') is-invalid @enderror" maxlength="255">
                    @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label" for="phone">{{ __('Phone') }}</label>
                    <input id="phone" type="tel" name="phone" value="{{ old('phone', $branch?->phone) }}" class="form-control @error('phone') is-invalid @enderror" maxlength="20">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label" for="latitude">{{ __('Latitude') }}</label>
                    <input id="latitude" name="latitude" inputmode="decimal" value="{{ old('latitude', $branch?->latitude) }}" class="form-control @error('latitude') is-invalid @enderror" placeholder="-6.7924">
                    @error('latitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label" for="longitude">{{ __('Longitude') }}</label>
                    <input id="longitude" name="longitude" inputmode="decimal" value="{{ old('longitude', $branch?->longitude) }}" class="form-control @error('longitude') is-invalid @enderror" placeholder="39.2083">
                    @error('longitude')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 mb-3 d-flex align-items-end">
                    @if ($branch?->latitude !== null && $branch?->longitude !== null)
                        <a class="btn btn-link px-0" href="https://www.openstreetmap.org/?mlat={{ $branch->latitude }}&amp;mlon={{ $branch->longitude }}#map=17/{{ $branch->latitude }}/{{ $branch->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('Open in maps') }} <i class="ti ti-external-link" aria-hidden="true"></i></a>
                    @endif
                </div>
                <p class="text-secondary mb-0 small">{{ __('Optional. Copy the coordinates from your map app (decimal degrees, both values together).') }}</p>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('tenant.branches.index', $tenant) }}" class="btn btn-link">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ $branch ? __('Save branch') : __('Create branch') }}</button>
            </div>
        </form>
    </div>
    @if ($branch)
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="list-group list-group-flush">
                    <a class="list-group-item list-group-item-action" href="{{ route('tenant.branches.hours.edit', ['tenant' => $tenant, 'branch' => $branch]) }}"><i class="ti ti-clock me-2" aria-hidden="true"></i>{{ __('Opening hours') }}</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('tenant.branches.tables.index', ['tenant' => $tenant, 'branch' => $branch]) }}"><i class="ti ti-armchair me-2" aria-hidden="true"></i>{{ __('Tables') }}</a>
                </div>
            </div>
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title">{{ __('Status') }}: <span class="badge {{ $branch->status->badgeClass() }}">{{ $branch->status->label() }}</span>
                        @if ($branch->is_primary)<span class="badge bg-primary-lt ms-1">{{ __('Primary') }}</span>@endif</h2>
                    <div class="d-grid gap-2">
                        @unless ($branch->is_primary)
                            <form method="POST" action="{{ route('tenant.branches.status', ['tenant' => $tenant, 'branch' => $branch]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $branch->isActive() ? 'inactive' : 'active' }}">
                                <button type="submit" class="btn w-100 {{ $branch->isActive() ? 'btn-outline-warning' : 'btn-outline-success' }}">{{ $branch->isActive() ? __('Deactivate branch') : __('Activate branch') }}</button>
                            </form>
                            @if ($canMakePrimary && $branch->isActive())
                                <form method="POST" action="{{ route('tenant.branches.primary', ['tenant' => $tenant, 'branch' => $branch]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-primary w-100">{{ __('Make primary branch') }}</button>
                                </form>
                            @endif
                            @if ($canDelete)
                                <form method="POST" action="{{ route('tenant.branches.destroy', ['tenant' => $tenant, 'branch' => $branch]) }}" onsubmit="return confirm(@js(__('Delete this branch? This cannot be undone.')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger w-100">{{ __('Delete branch') }}</button>
                                </form>
                            @endif
                        @else
                            <p class="text-secondary mb-0">{{ __('The primary branch cannot be deactivated or deleted.') }}</p>
                        @endunless
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
