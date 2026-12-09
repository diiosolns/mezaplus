{{-- Restaurant switcher (membership switching). Lists only the user's active memberships. --}}
@php
    $switcherMemberships = auth()->user()->activeMemberships()->with('tenant')->get()->sortBy('tenant.name');
@endphp
@if ($switcherMemberships->isNotEmpty() || $currentTenant)
    <div class="nav-item dropdown me-auto">
        <a href="#" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" data-testid="tenant-switcher">
            <i class="ti ti-building-store me-1" aria-hidden="true"></i><span class="visually-hidden">{{ __('Switch restaurant') }}: </span>
            <span class="text-truncate" style="max-width: 14rem">{{ $currentTenant?->name ?? __('My restaurants') }}</span>
        </a>
        <div class="dropdown-menu">
            <h6 class="dropdown-header">{{ __('Switch restaurant') }}</h6>
            @foreach ($switcherMemberships as $switcherMembership)
                <form method="POST" action="{{ route('account.restaurants.switch', $switcherMembership->tenant->slug) }}">
                    @csrf
                    <button type="submit" class="dropdown-item @if ($currentTenant?->id === $switcherMembership->tenant_id) active @endif">
                        {{ $switcherMembership->tenant->name }}
                        <span class="badge {{ $switcherMembership->tenant->status->badgeClass() }} ms-auto">{{ $switcherMembership->tenant->status->label() }}</span>
                    </button>
                </form>
            @endforeach
            <div class="dropdown-divider"></div>
            <a class="dropdown-item" href="{{ route('account.restaurants.index') }}">{{ __('All my restaurants') }}</a>
            @if (config('tenancy.registration.enabled'))
                <a class="dropdown-item" href="{{ route('register') }}">{{ __('Register another restaurant') }}</a>
            @endif
        </div>
    </div>
@endif
