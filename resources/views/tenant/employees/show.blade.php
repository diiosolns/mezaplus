@extends('layouts.tenant')
@section('title', $membership->user->name)
@section('content')
<div class="row row-cards">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ $membership->user->name }}
                    @if ($membership->is_owner)<span class="badge bg-purple-lt ms-1">{{ __('Owner') }}</span>@endif
                </h2>
                <dl class="mb-0">
                    <dt>{{ __('Email') }}</dt><dd>{{ $membership->user->email }}</dd>
                    <dt>{{ __('Status') }}</dt><dd><span class="badge {{ $membership->status->badgeClass() }}">{{ $membership->status->label() }}</span>
                        @if ($membership->user->status !== \App\Enums\UserStatus::Active)<span class="badge bg-red-lt ms-1">{{ __('Account suspended') }}</span>@endif</dd>
                    <dt>{{ __('Joined') }}</dt><dd>{{ $membership->joined_at ? \App\Support\DisplayTime::format($membership->joined_at) : '—' }}</dd>
                    @if ($membership->deactivated_at)
                        <dt>{{ __('Deactivated') }}</dt><dd>{{ \App\Support\DisplayTime::format($membership->deactivated_at) }}</dd>
                    @endif
                    <dt>{{ __('Roles') }}</dt>
                    <dd>@foreach ($membership->roles as $role)<span class="badge bg-blue-lt me-1">{{ __($role->name) }}</span>@endforeach</dd>
                    <dt>{{ __('Branch access') }}</dt>
                    <dd>{{ $membership->hasAllBranches() ? __('All branches') : ($membership->branches->pluck('name')->join(', ') ?: __('No branch')) }}</dd>
                </dl>
            </div>
            @if ($canDeactivate)
                <div class="card-footer">
                    <form method="POST" action="{{ route('tenant.employees.status', ['tenant' => $tenant, 'membership' => $membership]) }}">
                        @csrf @method('PATCH')
                        @if ($membership->isActive())
                            <input type="hidden" name="status" value="inactive">
                            <label class="form-label" for="reason">{{ __('Reason (optional)') }}</label>
                            <input id="reason" name="reason" class="form-control mb-2" maxlength="255">
                            <button type="submit" class="btn btn-outline-danger w-100" onclick="return confirm(@js(__('Deactivate this employee? Their access is revoked immediately.')))">{{ __('Deactivate employee') }}</button>
                        @else
                            <input type="hidden" name="status" value="active">
                            <button type="submit" class="btn btn-outline-success w-100">{{ __('Reactivate employee') }}</button>
                        @endif
                    </form>
                    @error('status')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                </div>
            @endif
        </div>
    </div>
    <div class="col-lg-8">
        @if ($canUpdate)
            <form method="POST" action="{{ route('tenant.employees.access.update', ['tenant' => $tenant, 'membership' => $membership]) }}" class="card mb-3" novalidate>
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">{{ __('Access') }}</h2></div>
                <div class="card-body">
                    @include('tenant.employees.partials.access-fields', [
                        'selectedRoles' => (array) old('roles', $membership->roles->pluck('public_id')->all()),
                        'selectedScope' => old('branch_scope', $membership->branch_scope->value),
                        'selectedBranches' => (array) old('branches', $membership->branches->pluck('public_id')->all()),
                    ])
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save access') }}</button></div>
            </form>
            <form method="POST" action="{{ route('tenant.employees.details.update', ['tenant' => $tenant, 'membership' => $membership]) }}" class="card mb-3" novalidate>
                @csrf @method('PUT')
                <div class="card-header"><h2 class="card-title">{{ __('Employee details') }}</h2></div>
                <div class="card-body row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label" for="employee_number">{{ __('Employee number') }}</label>
                        <input id="employee_number" name="employee_number" value="{{ old('employee_number', $membership->profile?->employee_number) }}" class="form-control @error('employee_number') is-invalid @enderror" maxlength="30">
                        @error('employee_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label" for="job_title">{{ __('Job title') }}</label>
                        <input id="job_title" name="job_title" value="{{ old('job_title', $membership->profile?->job_title) }}" class="form-control @error('job_title') is-invalid @enderror" maxlength="100">
                        @error('job_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label" for="phone">{{ __('Phone') }}</label>
                        <input id="phone" type="tel" name="phone" value="{{ old('phone', $membership->profile?->phone) }}" class="form-control @error('phone') is-invalid @enderror" maxlength="20">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save details') }}</button></div>
            </form>
        @else
            <div class="alert alert-info" role="status">
                {{ $membership->is_owner ? __('The owner\'s access cannot be changed. The owner can transfer ownership to another member.') : __('You can view this employee but not change their access.') }}
            </div>
        @endif

        @if ($canTransfer)
            <form method="POST" action="{{ route('tenant.employees.ownership', ['tenant' => $tenant, 'membership' => $membership]) }}" class="card card-borderless border-danger mb-3" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title text-danger">{{ __('Transfer ownership') }}</h2></div>
                <div class="card-body">
                    <p class="text-secondary">{{ __(':name will become the owner, with full control including billing. You will become a manager. Only the new owner can undo this.', ['name' => $membership->user->name]) }}</p>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="confirm_slug">{{ __('Type the restaurant address (:slug)', ['slug' => $tenant->slug]) }}</label>
                            <input id="confirm_slug" name="confirm_slug" class="form-control @error('confirm_slug') is-invalid @enderror" autocomplete="off" required>
                            @error('confirm_slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="password">{{ __('Your password') }}</label>
                            <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="current-password" required>
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-danger">{{ __('Transfer ownership') }}</button></div>
            </form>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Recent access changes') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($activity as $entry)
                    <div class="list-group-item">
                        <code>{{ $entry->action }}</code>
                        <span class="text-secondary small ms-2">{{ \App\Support\DisplayTime::format($entry->occurred_at) }}</span>
                    </div>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No changes recorded yet.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
