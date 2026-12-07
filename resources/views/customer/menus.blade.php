@extends('layouts.portal')
@section('title', __('Menus'))
@section('content')
<h1>{{ __('Menus') }}</h1>
@if ($branch)<p class="small text-secondary"><i class="ti ti-map-pin" aria-hidden="true"></i> {{ $branch->name }}</p>@endif
@forelse ($menus as $menu)
    <a href="{{ route('customer.menu', ['restaurant' => $tenant->slug, 'menu' => $menu['public_id']] + $query) }}" class="card card-link mb-2 text-reset text-decoration-none">
        <div class="card-body d-flex align-items-center gap-2">
            <div class="me-auto">
                <div class="fw-bold">{{ $menu['name'] }}</div>
                @if ($menu['description'])<div class="small text-secondary">{{ \Illuminate\Support\Str::limit($menu['description'], 100) }}</div>@endif
            </div>
            <span class="badge bg-secondary-lt">{{ trans_choice(':count item|:count items', $menu['item_count']) }}</span>
        </div>
    </a>
@empty
    <div class="text-center py-4">
        <p class="text-secondary">{{ __('No menu is available right now. Please ask staff.') }}</p>
        <a href="{{ route('customer.restaurant', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-brand">{{ __('Restaurant page') }}</a>
    </div>
@endforelse
@endsection
