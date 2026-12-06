@extends('layouts.marketing')
@section('title', __('Digital menus, QR codes, offers and loyalty'))
@section('content')
<section class="mp-hero py-6">
    <div class="container-xl py-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <span class="badge bg-white text-primary mb-3">{{ __('Now preparing our pilot with Tanzanian restaurants') }}</span>
                <h1 class="display-5 fw-bold">{{ __('Your menu, offers and loyalty — one QR code away.') }}</h1>
                <p class="lead text-secondary mt-3">{{ __('MezaPlus is a platform for restaurants to publish mobile-first menus, share permanent QR codes, run promotions and reward returning customers. Guests browse without installing an app.') }}</p>
                <div class="d-flex flex-wrap gap-2 mt-4">
                    <a href="{{ route('marketing.demo') }}" class="btn btn-light btn-lg">{{ __('Request a demo') }}</a>
                    <a href="{{ route('marketing.features') }}" class="btn btn-outline-light btn-lg">{{ __('See planned features') }}</a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container-xl">
        <h2 class="h1 text-center mb-2">{{ __('How it works') }}</h2>
        <p class="text-center text-secondary mb-5">{{ __('Scan. Discover. Enjoy. Return.') }}</p>
        <div class="row row-cards">
            @foreach ([
                ['ti-qrcode', __('Scan'), __('Guests scan a permanent QR code on the table or at the door.')],
                ['ti-tools-kitchen-2', __('Discover'), __('They browse your current menu, prices and offers in English or Swahili.')],
                ['ti-discount', __('Enjoy'), __('Staff confirm purchases and redeem offers at the counter.')],
                ['ti-heart-handshake', __('Return'), __('Verified customers earn loyalty points or visit stamps with your restaurant.')],
            ] as [$icon, $heading, $text])
                <div class="col-sm-6 col-lg-3">
                    <div class="card card-sm h-100">
                        <div class="card-body">
                            <span class="avatar bg-primary-lt mb-3"><i class="ti {{ $icon }} fs-2" aria-hidden="true"></i></span>
                            <h3 class="h3">{{ $heading }}</h3>
                            <p class="text-secondary mb-0">{{ $text }}</p>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="py-5 bg-body-tertiary">
    <div class="container-xl">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <h2 class="h1">{{ __('Built for restaurants in Tanzania') }}</h2>
                <p class="text-secondary mb-0">{{ __('Prices in Tanzanian shillings (TZS), East Africa Time, English and Swahili, and a lightweight design that works well on mobile data.') }}</p>
            </div>
            <div class="col-lg-4 text-lg-end">
                @if (config('tenancy.registration.enabled'))
                    <a href="{{ route('register') }}" class="btn btn-primary btn-lg">{{ __('Register your restaurant') }}</a>
                @endif
                <a href="{{ route('marketing.contact') }}" class="btn btn-outline-primary btn-lg">{{ __('Talk to us') }}</a>
            </div>
        </div>
    </div>
</section>
@endsection
