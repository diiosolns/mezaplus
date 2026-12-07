{{-- Mobile preview of the public menu header (Phase 07 renders the real page). All style values come from PublicBranding (allowlisted). --}}
@php($dark = $preview->theme === 'dark')
<div class="border rounded-3 overflow-hidden mx-auto shadow-sm brand-preview" style="max-width: 360px; {{ $preview->cssVariables() }} font-family: var(--brand-font); background: {{ $dark ? '#1a1d21' : '#ffffff' }}; color: {{ $dark ? '#f1f3f5' : '#1d273b' }};" data-layout="{{ $preview->layout }}" aria-label="{{ __('Menu preview') }}">
    <div style="height: 120px; background: var(--brand-primary); position: relative;">
        @if ($preview->cover)
            <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $preview->cover['public_id']]) }}" alt="" style="width: 100%; height: 120px; object-fit: cover; display: block;">
        @endif
    </div>
    <div class="p-3" style="margin-top: -36px; position: relative;">
        <div class="d-flex align-items-end gap-2 mb-2">
            <span class="avatar avatar-lg rounded" style="background: {{ $dark ? '#2b2f36' : '#ffffff' }}; border: 3px solid {{ $dark ? '#1a1d21' : '#ffffff' }};">
                @if ($preview->logo)
                    <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $preview->logo['public_id']]) }}" alt="" style="object-fit: contain; width: 100%; height: 100%;">
                @else
                    <span style="color: var(--brand-primary); font-weight: 700;">{{ mb_strtoupper(mb_substr($preview->displayName, 0, 2)) }}</span>
                @endif
            </span>
        </div>
        <div class="fw-bold fs-3">{{ $preview->displayName }}</div>
        @if ($preview->description)<div class="small opacity-75 mb-2">{{ \Illuminate\Support\Str::limit($preview->description, 120) }}</div>@endif
        <div class="d-flex gap-2 my-2">
            <span class="badge" style="background: var(--brand-primary); color: var(--brand-on-primary);">{{ __('Breakfast') }}</span>
            <span class="badge" style="border: 1px solid var(--brand-secondary); color: var(--brand-secondary); background: transparent;">{{ __('Drinks') }}</span>
        </div>
        <div class="{{ $preview->layout === 'grid' ? 'row g-2' : '' }}">
            @foreach ([__('Chips mayai'), __('Pilau'), __('Fresh juice'), __('Chapati')] as $i => $item)
                <div class="{{ $preview->layout === 'grid' ? 'col-6' : '' }}">
                    <div class="d-flex {{ $preview->layout === 'grid' ? 'flex-column' : 'align-items-center' }} gap-2 {{ $preview->layout === 'compact' ? 'py-1' : 'py-2' }} border-bottom" style="border-color: {{ $dark ? '#2b2f36' : '#e6e7e9' }} !important;">
                        @unless ($preview->layout === 'compact')
                            <span class="rounded" style="background: var(--brand-secondary); opacity: .25; {{ $preview->layout === 'grid' ? 'height: 64px; width: 100%;' : 'height: 40px; width: 40px; flex: none;' }}"></span>
                        @endunless
                        <span class="flex-fill">{{ $item }}</span>
                        <span class="fw-medium" style="color: var(--brand-primary);">{{ \App\Support\Money::format((string) (3000 + 1500 * $i).'.00', 'TZS') }}</span>
                    </div>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn w-100 mt-3" style="background: var(--brand-primary); color: var(--brand-on-primary);" tabindex="-1">{{ __('View offers') }}</button>
        @if ($preview->socialLinks !== [])
            <div class="small mt-2 opacity-75">{{ implode(' · ', array_column($preview->socialLinks, 'label')) }}</div>
        @endif
    </div>
</div>
