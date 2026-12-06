@extends('layouts.marketing')
@section('title', __('Frequently asked questions'))
@section('content')
<div class="container-xl py-5" style="max-width: 56rem">
    <h1 class="h1 mb-4">{{ __('Frequently asked questions') }}</h1>
    <div class="accordion" id="faq">
        @foreach ([
            [__('Is MezaPlus available now?'), __('Not yet. MezaPlus is being built in stages and prepared for a pilot with a small number of restaurants. Contact us if you would like to take part.')],
            [__('Do my customers need to install an app?'), __('No. Customers scan a QR code and browse in their phone\'s web browser without creating an account.')],
            [__('Which languages are supported?'), __('English and Swahili.')],
            [__('Which currency is used?'), __('Prices are shown in Tanzanian shillings (TZS).')],
            [__('Does MezaPlus process payments from my customers?'), __('No. MezaPlus does not take orders or payments for your restaurant. Your staff confirm purchases at the counter.')],
            [__('Do I need to reprint QR codes when my menu changes?'), __('No. QR codes are permanent and always show your latest published menu.')],
            [__('How much will it cost?'), __('Our pricing page shows indicative plans. Final pricing will be confirmed before launch.')],
        ] as $i => [$question, $answer])
            <div class="accordion-item">
                <h2 class="accordion-header" id="faq-h-{{ $i }}">
                    <button class="accordion-button @if ($i > 0) collapsed @endif" type="button" data-bs-toggle="collapse" data-bs-target="#faq-c-{{ $i }}" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" aria-controls="faq-c-{{ $i }}">{{ $question }}</button>
                </h2>
                <div id="faq-c-{{ $i }}" class="accordion-collapse collapse @if ($i === 0) show @endif" aria-labelledby="faq-h-{{ $i }}" data-bs-parent="#faq">
                    <div class="accordion-body text-secondary">{{ $answer }}</div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
