{{-- Public customer portal (SRS §11 customer layout, ADR-0017): mobile first, restaurant
     branding, no session, no Livewire. Search and category navigation are a small script
     (resources/js/portal.js); everything works without JavaScript. --}}
@php
    $brandTheme = in_array($brand->theme, ['light', 'dark'], true) ? $brand->theme : 'auto';
    $langUrl = fn (string $code) => request()->fullUrlWithQuery(['lang' => $code]);
    $logoUrl = $brand->logo ? route('customer.media', ['restaurant' => $tenant->slug, 'media' => $brand->logo['public_id']]) : null;
@endphp
<!doctype html>
<html lang="{{ $locale }}" data-bs-theme="{{ $brandTheme === 'dark' ? 'dark' : 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="{{ $brand->primaryColor }}">
    @hasSection('description')<meta name="description" content="@yield('description')">@endif
    <title>@yield('title') · {{ $brand->displayName }}</title>
    @if ($brandTheme === 'auto')
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) document.documentElement.setAttribute('data-bs-theme', 'dark');</script>
    @endif
    @if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css', 'resources/js/portal.js'])
    @endif
    <style>
        :root { {{ $brand->cssVariables() }} }
        body[data-layout="portal"] { font-family: var(--brand-font); }
        .portal-brand { background: var(--brand-primary); color: var(--brand-on-primary); }
        .portal-brand a, .portal-brand .btn-link { color: var(--brand-on-primary); }
        .portal-brand .portal-lang[aria-current="true"] { background: var(--brand-on-primary); color: var(--brand-primary); border-color: var(--brand-on-primary); }
        .btn-brand { background: var(--brand-primary); border-color: var(--brand-primary); color: var(--brand-on-primary); }
        .btn-brand:hover, .btn-brand:focus { filter: brightness(.92); color: var(--brand-on-primary); }
        .portal-chips { scrollbar-width: none; }
        .portal-chips::-webkit-scrollbar { display: none; }
        .portal-chip[aria-current="true"] { background: var(--brand-primary); color: var(--brand-on-primary); border-color: var(--brand-primary); }
        .portal-item:focus-visible, .portal-chip:focus-visible { outline: 3px solid var(--brand-secondary); outline-offset: 2px; }
        .portal-sticky { position: sticky; top: 0; z-index: 10; background: var(--tblr-body-bg); }
    </style>
</head>
<body data-layout="portal">
<a class="visually-hidden-focusable btn btn-brand m-2 position-absolute" href="#main">{{ __('Skip to content') }}</a>
<header class="portal-brand">
    <div class="container container-tight d-flex align-items-center gap-2 py-2">
        <a href="{{ route('customer.restaurant', ['restaurant' => $tenant->slug] + $query) }}" class="d-flex align-items-center gap-2 text-decoration-none me-auto">
            @if ($logoUrl)<img src="{{ $logoUrl }}" alt="" width="36" height="36" class="rounded bg-white object-fit-contain">@endif
            <span class="fw-bold">{{ $brand->displayName }}</span>
        </a>
        <a href="{{ route('customer.account', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-sm btn-link px-1" rel="nofollow" title="{{ __('My account') }}">
            <i class="ti ti-user-circle fs-2" aria-hidden="true"></i><span class="visually-hidden">{{ __('My account') }}</span>
        </a>
        <nav aria-label="{{ __('Language') }}" class="d-flex gap-1">
            @foreach (\App\Support\Locales::supported() as $code => $language)
                <a href="{{ $langUrl($code) }}" lang="{{ $code }}" hreflang="{{ $code }}" class="btn btn-sm portal-lang btn-link text-uppercase fw-semibold" @if ($locale === $code) aria-current="true" @endif title="{{ $language }}">{{ $code }}</a>
            @endforeach
        </nav>
    </div>
</header>
@if (($offerCount ?? 0) > 0 && ! request()->routeIs('customer.offers*', 'customer.voucher*'))
    <div class="bg-yellow-lt">
        <div class="container container-tight py-2">
            <a href="{{ route('customer.offers', ['restaurant' => $tenant->slug] + $query) }}" class="d-flex align-items-center gap-2 text-reset fw-medium">
                <i class="ti ti-gift" aria-hidden="true"></i>
                <span class="me-auto">{{ trans_choice(':count offer available today|:count offers available today', $offerCount) }}</span>
                <i class="ti ti-chevron-right" aria-hidden="true"></i>
            </a>
        </div>
    </div>
@endif
<main id="main" class="container container-tight py-3" tabindex="-1">
    @yield('content')
</main>
<footer class="container container-tight text-center small text-secondary py-4">
    <p class="mb-1">{{ __('Prices in :currency. Ask staff about allergens before ordering.', ['currency' => $tenant->currency]) }}</p>
    <p class="mb-0">{{ __('Powered by') }} <a href="{{ route('home') }}" class="text-reset">MezaPlus</a> · {{ __('We count visits anonymously; no account needed.') }}
        · <a href="{{ route('customer.feedback', ['restaurant' => $tenant->slug] + $query) }}" class="text-reset" rel="nofollow">{{ __('Leave feedback') }}</a>
        · <a href="{{ route('customer.account', ['restaurant' => $tenant->slug] + $query) }}#privacy" class="text-reset" rel="nofollow">{{ __('Privacy') }}</a></p>
</footer>
</body>
</html>
