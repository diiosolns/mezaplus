{{-- Mobile-first customer layout (SRS §11). Used by the customer portal from Phase 07 and by
     error pages under /r/{tenant}. Restaurant branding is injected by later phases through
     the restaurant_name / restaurant_logo sections. Lightweight: no Livewire unless needed. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ $themeAttribute ?? 'light' }}">
<head>
    @include('partials.head', ['title' => trim($__env->yieldContent('title'))])
</head>
<body data-layout="customer">
<div class="page">
    <header class="navbar d-print-none border-bottom">
        <div class="container container-tight d-flex align-items-center">
            <span class="navbar-brand text-reset">@hasSection('restaurant_name')@yield('restaurant_name')@else MezaPlus @endif</span>
            <div class="navbar-nav flex-row ms-auto align-items-center">
                @include('partials.locale-switcher')
                @include('partials.theme-switcher')
            </div>
        </div>
    </header>
    <main class="page-wrapper">
        <div class="container container-tight py-4">
            @yield('content')
        </div>
    </main>
    <footer class="footer footer-transparent text-center small text-secondary">
        {{ __('Powered by') }} <a href="{{ route('home') }}">MezaPlus</a>
    </footer>
</div>
@livewireScripts
</body>
</html>
