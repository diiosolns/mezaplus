@extends('layouts.tenant')
@section('title', __('My restaurants'))
@section('content')
<div class="card">
    <div class="card-header">
        <h2 class="card-title">{{ __('Restaurants you belong to') }}</h2>
        @if (config('tenancy.registration.enabled'))
            <div class="card-actions"><a href="{{ route('register') }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('Register another restaurant') }}</a></div>
        @endif
    </div>
    @if ($memberships->isEmpty())
        <div class="card-body">
            <div class="empty">
                <div class="empty-icon"><i class="ti ti-building-store fs-1" aria-hidden="true"></i></div>
                <p class="empty-title">{{ __('You are not a member of any restaurant yet.') }}</p>
                <p class="empty-subtitle text-secondary">{{ __('Register your restaurant, or ask a restaurant owner to add you to their team.') }}</p>
            </div>
        </div>
    @else
        <div class="list-group list-group-flush">
            @foreach ($memberships as $membership)
                <div class="list-group-item d-flex align-items-center">
                    <div class="flex-fill">
                        <div class="fw-bold">{{ $membership->tenant->name }}
                            @if ($current === $membership->tenant->slug)<span class="badge bg-primary-lt ms-1">{{ __('Last used') }}</span>@endif
                        </div>
                        <div class="text-secondary small">
                            <code>{{ $membership->tenant->slug }}</code> ·
                            {{ $membership->is_owner ? __('Owner') : __('Team member') }}
                        </div>
                    </div>
                    <span class="badge {{ $membership->tenant->status->badgeClass() }} me-3">{{ $membership->tenant->status->label() }}</span>
                    <form method="POST" action="{{ route('account.restaurants.switch', $membership->tenant->slug) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">{{ __('Open') }}</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
