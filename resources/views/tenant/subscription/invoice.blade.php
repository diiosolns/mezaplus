@extends('layouts.tenant')
@section('title', __('Invoice :number', ['number' => $invoice->invoice_number]))
@section('content')
<div class="mb-3"><a href="{{ route('tenant.subscription.show', $tenant) }}"><i class="ti ti-arrow-left me-1" aria-hidden="true"></i>{{ __('Back to subscription') }}</a></div>
<div class="row row-cards">
    <div class="col-lg-7">
        @include('partials.billing.invoice-document', ['invoice' => $invoice])
    </div>
    <div class="col-lg-5">
        @if ($invoice->isOpen())
            @if ($paymentInstructions !== '')
                <div class="card mb-3">
                    <div class="card-header"><h2 class="card-title">{{ __('How to pay') }}</h2></div>
                    <div class="card-body"><p class="mb-0" style="white-space: pre-line">{{ $paymentInstructions }}</p></div>
                </div>
            @endif
            <form method="POST" action="{{ route('tenant.subscription.payments.store', ['tenant' => $tenant, 'invoice' => $invoice]) }}" class="card" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">{{ __('I have paid') }}</h2></div>
                <div class="card-body">
                    <p class="text-secondary">{{ __('After paying by bank or mobile money, tell us the reference. MezaPlus confirms it and your access is updated immediately after confirmation.') }}</p>
                    @include('partials.billing.payment-fields')
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Send payment details') }}</button></div>
            </form>
        @endif
    </div>
</div>
@endsection
