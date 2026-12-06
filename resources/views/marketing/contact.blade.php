@extends('layouts.marketing')
@section('title', __('Contact'))
@section('content')
<div class="container-xl py-5">
    <div class="row g-4">
        <div class="col-lg-5">
            <h1 class="h1">{{ __('Contact us') }}</h1>
            <p class="text-secondary">{{ __('Questions about MezaPlus or the pilot? Reach us directly or send a message.') }}</p>
            <div class="card">
                <div class="list-group list-group-flush">
                    <a class="list-group-item list-group-item-action" href="tel:+{{ $contact->phoneDigits() }}">
                        <i class="ti ti-phone me-2" aria-hidden="true"></i>{{ $contact->phoneDisplay() }}
                    </a>
                    <a class="list-group-item list-group-item-action" href="{{ $contact->whatsappUrl() }}" rel="noopener" target="_blank">
                        <i class="ti ti-brand-whatsapp me-2" aria-hidden="true"></i>{{ __('WhatsApp') }}
                    </a>
                    <a class="list-group-item list-group-item-action" href="mailto:{{ $contact->email }}">
                        <i class="ti ti-mail me-2" aria-hidden="true"></i>{{ $contact->email }}
                    </a>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <livewire:marketing.inquiry-form type="contact" />
        </div>
    </div>
</div>
@endsection
