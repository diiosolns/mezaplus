@extends('layouts.portal')
@section('title', __('Welcome'))
@section('description', \Illuminate\Support\Str::limit((string) $brand->description, 150))
@section('content')
@if ($brand->cover)
    <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $brand->cover['public_id']]) }}" alt="{{ $brand->cover['alt'] ?? '' }}"
         class="w-100 rounded object-fit-cover mb-3" style="aspect-ratio: 16 / 7" decoding="async">
@endif
<h1 class="mb-1">{{ $brand->displayName }}</h1>
@if ($brand->description)<p class="text-secondary">{{ $brand->description }}</p>@endif

@if ($branches->count() > 1)
    <nav class="mb-3" aria-label="{{ __('Branches') }}">
        <h2 class="h4 mb-2">{{ __('Choose your branch') }}</h2>
        <div class="d-flex flex-wrap gap-2">
            @foreach ($branches as $option)
                <a href="{{ route('customer.restaurant', ['restaurant' => $tenant->slug, 'branch' => $option->slug]) }}"
                   class="btn btn-sm {{ $branch?->is($option) ? 'btn-brand' : 'btn-outline-secondary' }}" @if ($branch?->is($option)) aria-current="true" @endif>{{ $option->name }}</a>
            @endforeach
        </div>
    </nav>
@endif

@if ($branch)
    <div class="card mb-3">
        <div class="card-body py-2">
            <div class="d-flex align-items-center gap-2">
                <span class="badge {{ $openNow ? 'bg-green' : 'bg-secondary' }}">{{ $openNow ? __('Open now') : __('Closed now') }}</span>
                <span class="fw-medium">{{ $branch->name }}</span>
            </div>
            @if ($todayPeriods !== [])
                <div class="small text-secondary mt-1">{{ __('Today') }}: {{ collect($todayPeriods)->map(fn ($p) => $p[0]->format('H:i').'–'.$p[1]->format('H:i'))->implode(', ') }}</div>
            @endif
            @if ($branch->address)<div class="small text-secondary mt-1">{{ $branch->address }}</div>@endif
        </div>
    </div>
@endif

<h2 class="h3">{{ __('Menus') }}</h2>
@forelse ($menus as $menu)
    <a href="{{ route('customer.menu', ['restaurant' => $tenant->slug, 'menu' => $menu['public_id']] + $query) }}" class="card card-link mb-2 text-reset text-decoration-none">
        <div class="card-body d-flex align-items-center gap-2">
            <div class="me-auto">
                <div class="fw-bold">{{ $menu['name'] }}</div>
                @if ($menu['description'])<div class="small text-secondary">{{ \Illuminate\Support\Str::limit($menu['description'], 100) }}</div>@endif
            </div>
            <i class="ti ti-chevron-right" aria-hidden="true"></i>
        </div>
    </a>
@empty
    <p class="text-secondary">{{ $branches->count() > 1 && ! $branch ? __('Choose your branch to see its menus.') : __('No menu is available right now. Please ask staff.') }}</p>
@endforelse

@if ($brand->phone || $brand->email || $brand->website || $brand->socialLinks !== [])
    <h2 class="h3 mt-4">{{ __('Contact') }}</h2>
    <div class="d-flex flex-wrap gap-2">
        @if ($brand->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $brand->phone) }}" class="btn btn-outline-secondary btn-sm"><i class="ti ti-phone me-1" aria-hidden="true"></i>{{ $brand->phone }}</a>@endif
        @if ($brand->email)<a href="mailto:{{ $brand->email }}" class="btn btn-outline-secondary btn-sm"><i class="ti ti-mail me-1" aria-hidden="true"></i>{{ __('Email') }}</a>@endif
        @if ($brand->website)<a href="{{ $brand->website }}" class="btn btn-outline-secondary btn-sm" rel="noopener nofollow" target="_blank"><i class="ti ti-world me-1" aria-hidden="true"></i>{{ __('Website') }}</a>@endif
        @foreach ($brand->socialLinks as $link)
            <a href="{{ $link['url'] }}" class="btn btn-outline-secondary btn-sm" rel="noopener nofollow" target="_blank">{{ $link['label'] }}</a>
        @endforeach
    </div>
@endif
@endsection
