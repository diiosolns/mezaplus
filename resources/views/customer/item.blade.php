@extends('layouts.portal')
@section('title', $item['name'])
@section('description', \Illuminate\Support\Str::limit((string) $item['description'], 150))
@section('content')
@php
    $photos = collect($item['images'])->sortByDesc('primary')->values();
@endphp
<a href="{{ route('customer.menu', ['restaurant' => $tenant->slug, 'menu' => $menu['public_id']] + $query) }}" class="btn btn-link px-0 mb-2">
    <i class="ti ti-arrow-left me-1" aria-hidden="true"></i>{{ $menu['name'] }} · {{ $category }}
</a>
<article>
    @if ($photos->isNotEmpty())
        <div class="d-flex gap-2 overflow-auto mb-3 portal-chips">
            @foreach ($photos as $photo)
                <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $photo['media']]) }}" alt="{{ $photo['alt'] }}"
                     class="rounded object-fit-cover flex-shrink-0" style="width: {{ $photos->count() > 1 ? '85%' : '100%' }}; aspect-ratio: 4 / 3" @unless ($loop->first) loading="lazy" @endunless decoding="async">
            @endforeach
        </div>
    @endif
    <div class="d-flex justify-content-between align-items-start gap-2">
        <h1 class="mb-1">{{ $item['name'] }}</h1>
        <span class="h2 mb-0 text-nowrap">{{ $item['price'] }}</span>
    </div>
    @if ($item['description'])<p>{{ $item['description'] }}</p>@endif

    <div class="d-flex flex-wrap gap-1 mb-3">
        @foreach ($item['dietary_tags'] as $tag)<span class="badge bg-green-lt">{{ $tag }}</span>@endforeach
        @if ($item['preparation_minutes'])<span class="badge bg-secondary-lt"><i class="ti ti-clock me-1" aria-hidden="true"></i>{{ __('About :count min', ['count' => $item['preparation_minutes']]) }}</span>@endif
    </div>

    @if ($item['sizes'] !== [])
        <h2 class="h3">{{ __('Sizes') }}</h2>
        <ul class="list-group mb-3">
            @foreach ($item['sizes'] as $size)
                <li class="list-group-item d-flex justify-content-between"><span>{{ $size['name'] }}</span><span class="fw-bold">{{ $size['price'] }}</span></li>
            @endforeach
        </ul>
    @endif

    @foreach ($item['modifiers'] as $group)
        <h2 class="h3 mb-1">{{ $group['name'] }}</h2>
        @if ($group['min'] > 0 || $group['max'])
            <p class="small text-secondary mb-1">
                @if ($group['min'] > 0 && $group['max']) {{ __('Choose :min to :max', ['min' => $group['min'], 'max' => $group['max']]) }}
                @elseif ($group['min'] > 0) {{ __('Choose at least :min', ['min' => $group['min']]) }}
                @else {{ __('Choose up to :max', ['max' => $group['max']]) }} @endif
            </p>
        @endif
        <ul class="list-group mb-3">
            @foreach ($group['options'] as $option)
                <li class="list-group-item d-flex justify-content-between"><span>{{ $option['name'] }}</span>@if ($option['price'])<span>{{ $option['price'] }}</span>@endif</li>
            @endforeach
        </ul>
    @endforeach

    @if ($item['allergens'] !== [])
        <div class="alert alert-warning" role="note">
            <strong>{{ __('Allergens') }}:</strong> {{ implode(', ', $item['allergens']) }}
        </div>
    @endif
    <p class="small text-secondary">{{ __('Order from staff. Prices and availability can change.') }}</p>
</article>
@endsection
