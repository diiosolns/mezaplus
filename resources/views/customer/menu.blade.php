@extends('layouts.portal')
@section('title', $menu['name'])
@section('description', \Illuminate\Support\Str::limit((string) ($menu['description'] ?? $brand->description), 150))
@section('content')
@php $layout = $brand->layout; @endphp
<h1 class="mb-1">{{ $menu['name'] }}</h1>
@if ($menu['description'])<p class="text-secondary">{{ $menu['description'] }}</p>@endif
@if ($branch)<p class="small text-secondary mb-2"><i class="ti ti-map-pin" aria-hidden="true"></i> {{ $branch->name }}</p>@endif

<div class="portal-sticky py-2" data-menu-nav>
    <form role="search" class="mb-2" onsubmit="return false">
        <label class="visually-hidden" for="menu-search">{{ __('Search the menu') }}</label>
        <input id="menu-search" type="search" class="form-control" placeholder="{{ __('Search the menu') }}" autocomplete="off" data-menu-search hidden>
    </form>
    <nav aria-label="{{ __('Categories') }}" class="portal-chips d-flex gap-2 overflow-auto pb-1" data-category-beacon="{{ route('customer.beacon.category', ['restaurant' => $tenant->slug] + $query) }}">
        @foreach ($menu['categories'] as $category)
            <a href="#c-{{ $category['public_id'] }}" class="portal-chip btn btn-sm btn-outline-secondary rounded-pill text-nowrap" data-chip>{{ $category['name'] }}</a>
        @endforeach
    </nav>
</div>
<p class="visually-hidden" aria-live="polite" data-search-status></p>
<p class="text-secondary py-4 text-center" data-search-empty hidden>{{ __('Nothing matches your search.') }}</p>

@if ($menu['featured'] !== [])
    <section class="mt-3" aria-labelledby="featured" data-section>
        <h2 id="featured" class="h3">{{ __('Featured') }}</h2>
        @foreach ($menu['featured'] as $item)
            @include('customer._item', ['item' => $item])
        @endforeach
    </section>
@endif

@foreach ($menu['categories'] as $category)
    <section id="c-{{ $category['public_id'] }}" class="mt-4" aria-labelledby="h-{{ $category['public_id'] }}" data-section>
        @if ($category['image'] && $layout !== 'compact')
            <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $category['image'], 'variant' => 'thumb']) }}" alt="" class="w-100 rounded object-fit-cover mb-2" style="max-height: 9rem" loading="lazy" decoding="async">
        @endif
        <h2 id="h-{{ $category['public_id'] }}" class="h2 mb-0">{{ $category['name'] }}</h2>
        @if ($category['description'])<p class="text-secondary small mb-1">{{ $category['description'] }}</p>@endif
        @foreach ($category['items'] as $item)
            @include('customer._item', ['item' => $item])
        @endforeach
        @foreach ($category['children'] as $child)
            <div data-section>
                <h3 class="h4 mt-3 mb-0 text-secondary">{{ $child['name'] }}</h3>
                @foreach ($child['items'] as $item)
                    @include('customer._item', ['item' => $item])
                @endforeach
            </div>
        @endforeach
    </section>
@endforeach

@if ($otherMenus !== [])
    <nav class="mt-4" aria-label="{{ __('Other menus') }}">
        <h2 class="h3">{{ __('Other menus') }}</h2>
        <div class="d-flex flex-wrap gap-2">
            @foreach ($otherMenus as $other)
                <a href="{{ route('customer.menu', ['restaurant' => $tenant->slug, 'menu' => $other['public_id']] + $query) }}" class="btn btn-outline-secondary">{{ $other['name'] }}</a>
            @endforeach
        </div>
    </nav>
@endif
@endsection
