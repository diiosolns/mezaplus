@extends('layouts.tenant')
@section('title', __('Dashboard'))
@section('content')
@if (request()->boolean('verified'))
    <div class="alert alert-success" role="status">{{ __('Your email address has been verified.') }}</div>
@endif
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ __('Welcome, :name', ['name' => $user->name]) }}</h2>
                <div class="empty">
                    <div class="empty-icon"><i class="ti ti-building-store fs-1" aria-hidden="true"></i></div>
                    <p class="empty-title">{{ __('You are not a member of any restaurant yet.') }}</p>
                    <p class="empty-subtitle text-secondary">{{ __('When a restaurant adds you to its team, it will appear here.') }}</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <h3 class="card-title">{{ __('Your account') }}</h3>
                <dl class="mb-0">
                    <dt>{{ __('Email address') }}</dt><dd>{{ $user->email }}</dd>
                    <dt>{{ __('Last sign-in') }}</dt><dd>{{ \App\Support\DisplayTime::format($user->last_login_at) ?: '—' }}</dd>
                </dl>
                <a href="{{ route('account.profile') }}" class="btn btn-outline-primary mt-3">{{ __('Edit profile') }}</a>
            </div>
        </div>
    </div>
</div>
@endsection
