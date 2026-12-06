@inject('platformSettings', 'App\Services\Platform\PlatformSettingsService')
@php($contact = $platformSettings->contactDetails())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ $themeAttribute ?? 'light' }}">
<head>
    @include('partials.head', ['title' => trim($__env->yieldContent('title'))])
    <meta name="description" content="@yield('description', __('Digital menus, QR codes, offers and loyalty for restaurants in Tanzania.'))">
</head>
<body class="layout-fluid" data-layout="marketing">
<div class="page">
    <header class="navbar navbar-expand-md d-print-none sticky-top border-bottom">
        <div class="container-xl">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#marketing-nav" aria-controls="marketing-nav" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a href="{{ route('home') }}" class="navbar-brand navbar-brand-autodark me-md-3 text-reset text-decoration-none">@include('partials.brand')</a>
            <div class="navbar-nav flex-row order-md-last align-items-center">
                @include('partials.locale-switcher')
                @include('partials.theme-switcher')
                @auth
                    @include('partials.user-menu')
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-primary ms-2">{{ __('Sign in') }}</a>
                    @if (config('tenancy.registration.enabled'))
                        <a href="{{ route('register') }}" class="btn btn-primary ms-2 d-none d-sm-inline-flex">{{ __('Register') }}</a>
                    @endif
                @endauth
            </div>
            <div class="collapse navbar-collapse" id="marketing-nav">
                <ul class="navbar-nav">
                    @foreach ([
                        'marketing.features' => __('Features'),
                        'marketing.pricing' => __('Pricing'),
                        'marketing.demo' => __('Demo'),
                        'marketing.faq' => __('FAQ'),
                        'marketing.contact' => __('Contact'),
                    ] as $routeName => $label)
                        <li class="nav-item @if (request()->routeIs($routeName)) active @endif">
                            <a class="nav-link" href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @endif>{{ $label }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </header>

    <main class="page-wrapper" id="content">
        @yield('content')
    </main>

    <footer class="footer footer-transparent d-print-none border-top">
        <div class="container-xl">
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    @include('partials.brand')
                    <p class="text-secondary mt-2 mb-0">{{ __('Scan. Discover. Enjoy. Return.') }}</p>
                </div>
                <div class="col-md-6 text-md-end">
                    <div><i class="ti ti-phone me-1" aria-hidden="true"></i><a href="tel:+{{ $contact->phoneDigits() }}">{{ $contact->phoneDisplay() }}</a></div>
                    <div><i class="ti ti-mail me-1" aria-hidden="true"></i><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></div>
                    <div class="text-secondary small mt-2">&copy; {{ now()->year }} MezaPlus</div>
                </div>
            </div>
        </div>
    </footer>
</div>
@livewireScripts
</body>
</html>
