{{-- Workspace layout for restaurant staff (SRS §11 tenant layout). In Phase 01 it hosts the
     signed-in account area; Phase 02 adds the restaurant switcher and tenant navigation. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ $themeAttribute ?? 'light' }}">
<head>
    @include('partials.head', ['title' => trim($__env->yieldContent('title'))])
    <meta name="robots" content="noindex">
</head>
<body data-layout="tenant">
<div class="page">
    <header class="navbar navbar-expand-md d-print-none">
        <div class="container-xl">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#workspace-nav" aria-controls="workspace-nav" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a href="{{ route('account.dashboard') }}" class="navbar-brand text-reset text-decoration-none me-md-3">@include('partials.brand')</a>
            <div class="navbar-nav flex-row order-md-last align-items-center">
                @include('partials.locale-switcher')
                @include('partials.theme-switcher')
                @include('partials.user-menu')
            </div>
        </div>
    </header>
    <header class="navbar-expand-md">
        <div class="collapse navbar-collapse" id="workspace-nav">
            <div class="navbar">
                <div class="container-xl">
                    <ul class="navbar-nav">
                        @foreach (\App\Support\Navigation\NavigationBuilder::for('account') as $item)
                            <li class="nav-item @if ($item['active']) active @endif">
                                <a class="nav-link" href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif>
                                    <span class="nav-link-icon"><i class="ti {{ $item['icon'] }}" aria-hidden="true"></i></span>
                                    <span class="nav-link-title">{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </header>
    <div class="page-wrapper">
        <div class="page-header d-print-none">
            <div class="container-xl">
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
