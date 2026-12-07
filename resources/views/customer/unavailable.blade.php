{{-- Shown for unknown or inactive QR codes, unknown restaurants and pages that are not
     public (404, all identical so nothing can be probed), and for restaurants whose plan
     does not show the menu right now (503). Standalone: needs no branding or session. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $status === 503 ? __('Menu temporarily unavailable') : __('Not available') }} · MezaPlus</title>
    @if (file_exists(public_path('hot')) || file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="d-flex flex-column min-vh-100 align-items-center justify-content-center p-3 text-center">
<main class="container container-tight">
    <i class="ti ti-qrcode-off display-5 text-secondary" aria-hidden="true"></i>
    @if ($status === 503)
        <h1 class="mt-3">{{ __('Menu temporarily unavailable') }}</h1>
        <p class="text-secondary">{{ __(':restaurant cannot show its menu right now. Please ask staff.', ['restaurant' => $restaurant?->name ?? __('This restaurant')]) }}</p>
    @else
        <h1 class="mt-3">{{ __('Not available') }}</h1>
        <p class="text-secondary">{{ __('This code or page is not active. Please ask staff for the menu.') }}</p>
        @if ($restaurant)
            <a href="{{ route('customer.restaurant', $restaurant->slug) }}" class="btn btn-primary">{{ __('Go to :restaurant', ['restaurant' => $restaurant->name]) }}</a>
        @endif
    @endif
    <p class="small text-secondary mt-4">MezaPlus</p>
</main>
</body>
</html>
