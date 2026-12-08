{{-- Standalone error layout: no database queries, no session requirement, no Livewire.
     Safe to render for 500/503 while the database or session store is unavailable. --}}
@php($context = \App\Support\ErrorContext::for(request(), (int) trim($__env->yieldContent('code'))))
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ $themeAttribute ?? 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (function () {
            var pref = @json($themePreference ?? 'auto');
            var theme = pref === 'dark' || pref === 'light' ? pref
                : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-bs-theme', theme);
        })();
    </script>
    @if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="d-flex flex-column" data-layout="error" data-error-area="{{ $context['area'] }}">
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="empty">
            <div class="mb-3">@include('partials.brand')</div>
            <div class="mp-error-code">@yield('code')</div>
            <h1 class="empty-title mt-3">@yield('title')</h1>
            <p class="empty-subtitle text-secondary">@yield('message')</p>
            <div class="empty-action">
                <a href="{{ $context['url'] }}" class="btn btn-primary" data-error-return>
                    <i class="ti ti-arrow-left me-1" aria-hidden="true"></i>{{ $context['label'] }}
                </a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
