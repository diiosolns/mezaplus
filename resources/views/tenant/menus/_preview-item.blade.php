@php $photo = collect($item['images'])->firstWhere('primary', true); @endphp
<div class="d-flex gap-3 py-3 border-bottom">
    @if ($photo)
        <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $photo['media']]) }}" alt="{{ $photo['alt'] }}" class="rounded object-fit-cover" width="72" height="72" loading="lazy">
    @endif
    <div class="flex-fill">
        <div class="d-flex justify-content-between gap-2">
            <h4 class="mb-0">{{ $item['name'] }}</h4>
            <span class="fw-bold text-nowrap">{{ $item['price'] }}</span>
        </div>
        @if ($item['description'])<p class="text-secondary small mb-1">{{ $item['description'] }}</p>@endif
        @if ($item['sizes'] !== [])
            <div class="small">@foreach ($item['sizes'] as $size)<span class="me-2">{{ $size['name'] }} · {{ $size['price'] }}</span>@endforeach</div>
        @endif
        <div class="d-flex flex-wrap gap-1 mt-1">
            @foreach ($item['dietary_tags'] as $tag)<span class="badge bg-green-lt">{{ $tag }}</span>@endforeach
            @if ($item['preparation_minutes'])<span class="badge bg-secondary-lt"><i class="ti ti-clock me-1" aria-hidden="true"></i>{{ __(':count min', ['count' => $item['preparation_minutes']], $locale) }}</span>@endif
        </div>
        @if ($item['allergens'] !== [])
            <div class="small text-secondary mt-1">{{ __('Contains: :list', ['list' => implode(', ', $item['allergens'])], $locale) }}</div>
        @endif
        @foreach ($item['modifiers'] as $group)
            <div class="small mt-1"><span class="fw-medium">{{ $group['name'] }}:</span>
                {{ collect($group['options'])->map(fn ($o) => $o['name'].($o['price'] ? ' ('.$o['price'].')' : ''))->implode(', ') }}
            </div>
        @endforeach
    </div>
</div>
