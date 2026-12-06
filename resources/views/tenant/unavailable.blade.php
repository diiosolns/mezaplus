@extends('layouts.tenant')
@section('title', $tenant->name)
@section('content')
<div class="empty">
    <div class="empty-icon"><i class="ti ti-lock fs-1" aria-hidden="true"></i></div>
    @switch($tenant->status)
        @case(\App\Enums\Tenancy\TenantStatus::Pending)
            <p class="empty-title">{{ __('This restaurant is awaiting approval.') }}</p>
            <p class="empty-subtitle text-secondary">{{ __('The MezaPlus team is reviewing the registration. The owner will be able to use the full workspace once it is approved.') }}</p>
            @break
        @case(\App\Enums\Tenancy\TenantStatus::Suspended)
            <p class="empty-title">{{ __('This restaurant is suspended.') }}</p>
            <p class="empty-subtitle text-secondary">{{ __('Its workspace is unavailable. Please contact MezaPlus support.') }}</p>
            @break
        @default
            <p class="empty-title">{{ __('This restaurant is no longer available.') }}</p>
            <p class="empty-subtitle text-secondary">{{ __('It has been archived. Please contact MezaPlus support if you think this is a mistake.') }}</p>
    @endswitch
    <div class="empty-action">
        <a href="{{ route('account.restaurants.index') }}" class="btn btn-primary">{{ __('My restaurants') }}</a>
    </div>
</div>
@endsection
