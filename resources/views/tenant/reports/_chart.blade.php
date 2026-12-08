{{--
    Daily columns for one measure (ADR-0021 §22). One series, so no legend; the hover title on
    each column gives the exact value, and the daily table (Reports) is the table view.
    $series: date => value (int), $label: what is counted.
--}}
@php
    $values = array_values($series);
    $dates = array_keys($series);
    $max = max(1, max($values ?: [0]));
    $count = max(1, count($values));
    $w = 640; $h = 140; $pad = 18;
    $slot = ($w - 2) / $count;
    $bar = max(2, min(24, $slot - 2));
@endphp
<figure class="mb-0">
    <svg viewBox="0 0 {{ $w }} {{ $h + $pad }}" class="w-100" role="img" aria-label="{{ __(':label per day, highest :max', ['label' => $label, 'max' => number_format($max)]) }}" style="max-height: 11rem">
        <line x1="0" y1="{{ $h }}" x2="{{ $w }}" y2="{{ $h }}" stroke="var(--tblr-border-color)" stroke-width="1"/>
        <line x1="0" y1="0.5" x2="{{ $w }}" y2="0.5" stroke="var(--tblr-border-color)" stroke-width="1" stroke-dasharray="2 4"/>
        <text x="{{ $w }}" y="11" text-anchor="end" font-size="10" fill="var(--tblr-secondary)">{{ number_format($max) }}</text>
        @foreach ($values as $i => $v)
            @php $bh = $v > 0 ? max(2, ($h - 14) * $v / $max) : 0; $x = 1 + $i * $slot + ($slot - $bar) / 2; @endphp
            <g>
                <title>{{ \Carbon\CarbonImmutable::parse($dates[$i])->translatedFormat('D j M') }}: {{ number_format($v) }}</title>
                <rect x="{{ $x - 1 }}" y="0" width="{{ $bar + 2 }}" height="{{ $h }}" fill="transparent"/>
                @if ($bh > 0)<rect x="{{ $x }}" y="{{ $h - $bh }}" width="{{ $bar }}" height="{{ $bh }}" rx="{{ min(4, $bar / 2) }}" fill="var(--tblr-primary)"/>@endif
            </g>
        @endforeach
        <text x="0" y="{{ $h + 13 }}" font-size="10" fill="var(--tblr-secondary)">{{ \Carbon\CarbonImmutable::parse($dates[0] ?? now())->translatedFormat('j M') }}</text>
        <text x="{{ $w }}" y="{{ $h + 13 }}" text-anchor="end" font-size="10" fill="var(--tblr-secondary)">{{ \Carbon\CarbonImmutable::parse(end($dates) ?: now())->translatedFormat('j M') }}</text>
    </svg>
    <figcaption class="small text-secondary">{{ $label }}</figcaption>
</figure>
