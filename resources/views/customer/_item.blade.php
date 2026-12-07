@php
    $photo = collect($item['images'])->firstWhere('primary', true) ?? ($item['images'][0] ?? null);
    $search = mb_strtolower(implode(' ', [$item['name'], $item['description'], implode(' ', $item['dietary_tags'])]));
@endphp
<a href="{{ route('customer.item', ['restaurant' => $tenant->slug, 'item' => $item['public_id']] + $query) }}"
   class="portal-item d-flex gap-3 py-3 border-bottom text-reset text-decoration-none" data-item data-text="{{ $search }}">
    @if ($photo && $layout !== 'compact')
        <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $photo['media'], 'variant' => 'thumb']) }}" alt="{{ $photo['alt'] }}"
             class="rounded object-fit-cover flex-shrink-0" width="{{ $layout === 'grid' ? 112 : 80 }}" height="{{ $layout === 'grid' ? 112 : 80 }}" loading="lazy" decoding="async">
    @endif
    <span class="flex-fill min-w-0">
        <span class="d-flex justify-content-between gap-2">
            <span class="fw-bold">{{ $item['name'] }}</span>
            <span class="fw-bold text-nowrap">{{ $item['price'] }}</span>
        </span>
        @if ($item['description'] && $layout !== 'compact')<span class="d-block text-secondary small text-truncate-2">{{ \Illuminate\Support\Str::limit($item['description'], 140) }}</span>@endif
        <span class="d-flex flex-wrap gap-1 mt-1">
            @foreach ($item['dietary_tags'] as $tag)<span class="badge bg-green-lt">{{ $tag }}</span>@endforeach
            @if ($item['sizes'] !== [])<span class="badge bg-secondary-lt">{{ trans_choice(':count size|:count sizes', count($item['sizes'])) }}</span>@endif
        </span>
    </span>
</a>
