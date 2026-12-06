<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ $themeAttribute ?? 'light' }}" data-bs-navbar-position="vertical">
<head>
    @include('partials.head', ['title' => trim($__env->yieldContent('title'))])
    <meta name="robots" content="noindex">
</head>
<body data-layout="platform">
<div class="page">
    <aside class="navbar navbar-vertical navbar-expand-lg">
        <div class="container-fluid">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#platform-sidebar" aria-controls="platform-sidebar" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a href="{{ route('platform.dashboard') }}" class="navbar-brand text-reset text-decoration-none">
                @include('partials.brand') <span class="badge bg-primary-lt ms-1">{{ __('Platform') }}</span>
            </a>
            <div class="navbar-nav flex-row d-lg-none">
                @include('partials.user-menu')
            </div>
            <div class="collapse navbar-collapse" id="platform-sidebar">
                <ul class="navbar-nav pt-lg-3">
                    @foreach (\App\Support\Navigation\NavigationBuilder::for('platform') as $item)
                        <li class="nav-item @if ($item['active']) active @endif">
                            <a class="nav-link" href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif>
                                <span class="nav-link-icon"><i class="ti {{ $item['icon'] }}" aria-hidden="true"></i></span>
                                <span class="nav-link-title">{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('account.dashboard') }}">
                            <span class="nav-link-icon"><i class="ti ti-arrow-left" aria-hidden="true"></i></span>
                            <span class="nav-link-title">{{ __('My account') }}</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </aside>
    <header class="navbar navbar-expand-md d-none d-lg-flex d-print-none">
        <div class="container-xl">
            <div class="navbar-nav flex-row order-md-last align-items-center ms-auto">
                @include('partials.locale-switcher')
                @include('partials.theme-switcher')
                @include('partials.user-menu')
            </div>
        </div>
    </header>
    <div class="page-wrapper">
        <div class="page-header d-print-none">
            <div class="container-xl">
                <div class="page-pretitle">{{ __('Platform administration') }}</div>
                <h1 class="page-title">@yield('title')</h1>
            </div>
        </div>
        <div class="page-body">
            <div class="container-xl">
                @include('partials.flash')
                @yield('content')
            </div>
        </div>
    </div>
</div>
@livewireScripts
</body>
</html>
