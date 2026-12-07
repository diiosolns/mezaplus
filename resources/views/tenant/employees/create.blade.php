@extends('layouts.tenant')
@section('title', __('Add employee'))
@section('content')
<div class="row">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('tenant.employees.store', $tenant) }}" class="card" novalidate x-data="{ method: @js(old('method', 'invite')) }">
            @csrf
            <div class="card-body">
                <fieldset class="mb-3">
                    <legend class="form-label">{{ __('How to add them') }}</legend>
                    <label class="form-check">
                        <input class="form-check-input" type="radio" name="method" value="invite" x-model="method">
                        <span class="form-check-label">{{ __('Send an invitation') }}
                            <span class="d-block text-secondary small">{{ __('They accept from the email link and choose their own password. The link expires in :days days.', ['days' => config('tenancy.invitations.ttl_days')]) }}</span>
                        </span>
                    </label>
                    <label class="form-check">
                        <input class="form-check-input" type="radio" name="method" value="add" x-model="method">
                        <span class="form-check-label">{{ __('Add directly') }}
                            <span class="d-block text-secondary small">{{ __('An existing MezaPlus account joins at once; a new email gets an account and a link to set a password.') }}</span>
                        </span>
                    </label>
                    @error('method')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </fieldset>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required" for="email">{{ __('Email') }}</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" maxlength="191" required autocomplete="off">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="name">{{ __('Full name') }}</label>
                        <input id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" maxlength="120">
                        <small class="form-hint" x-show="method === 'add'">{{ __('Required when the person does not have an account yet.') }}</small>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label" for="job_title">{{ __('Job title') }}</label>
                        <input id="job_title" name="job_title" value="{{ old('job_title') }}" class="form-control @error('job_title') is-invalid @enderror" maxlength="100">
                        @error('job_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label" for="phone">{{ __('Phone') }}</label>
                        <input id="phone" type="tel" name="phone" value="{{ old('phone') }}" class="form-control @error('phone') is-invalid @enderror" maxlength="20" placeholder="+255 7xx xxx xxx">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 mb-3" x-show="method === 'add'">
                        <label class="form-label" for="employee_number">{{ __('Employee number') }}</label>
                        <input id="employee_number" name="employee_number" value="{{ old('employee_number') }}" class="form-control @error('employee_number') is-invalid @enderror" maxlength="30">
                        @error('employee_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                @include('tenant.employees.partials.access-fields', [
                    'selectedRoles' => (array) old('roles', []),
                    'selectedScope' => old('branch_scope', 'selected'),
                    'selectedBranches' => (array) old('branches', []),
                ])
            </div>
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ route('tenant.employees.index', $tenant) }}" class="btn btn-link">{{ __('Cancel') }}</a>
                <button type="submit" class="btn btn-primary">
                    <span x-show="method === 'invite'">{{ __('Send invitation') }}</span>
                    <span x-show="method === 'add'" x-cloak>{{ __('Add employee') }}</span>
                </button>
            </div>
        </form>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body text-secondary">
                <h3 class="card-title">{{ __('About access') }}</h3>
                <p>{{ __('Roles decide what someone can do; branch access decides where. You can only give roles and branches that you have yourself.') }}</p>
                <p class="mb-0">{{ __('Ownership cannot be given here. The owner can transfer ownership from an employee\'s page.') }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
