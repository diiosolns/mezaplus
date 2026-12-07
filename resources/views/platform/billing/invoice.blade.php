@extends('layouts.platform')
@section('title', __('Invoice :number', ['number' => $invoice->invoice_number]))
@section('content')
@include('platform.billing._tabs')
<div class="row row-cards">
    <div class="col-lg-7">
        @include('partials.billing.invoice-document', ['invoice' => $invoice])
    </div>
    <div class="col-lg-5">
        @if ($canManage && $invoice->isOpen())
            <form method="POST" action="{{ route('platform.invoices.payments.store', ['billingInvoice' => $invoice->public_id]) }}" class="card" novalidate>
                @csrf
                <div class="card-header"><h2 class="card-title">{{ __('Record a payment') }}</h2></div>
                <div class="card-body">
                    <p class="text-secondary">{{ __('Only record money you have verified in the bank or mobile money statement. Recorded payments are confirmed immediately.') }}</p>
                    @include('partials.billing.payment-fields')
                </div>
                <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Record payment') }}</button></div>
            </form>
            @if ((float) $invoice->amount_paid === 0.0)
                <form method="POST" action="{{ route('platform.invoices.void', ['billingInvoice' => $invoice->public_id]) }}" class="card mt-3 border-danger">
                    @csrf
                    <div class="card-body">
                        <label class="form-label required" for="reason">{{ __('Cancel this invoice') }}</label>
                        <input id="reason" name="reason" class="form-control @error('reason') is-invalid @enderror" maxlength="255" required placeholder="{{ __('Reason') }}">
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <button class="btn btn-outline-danger mt-2" onclick="return confirm(@js(__('Cancel this invoice? Pending payment notices on it are rejected.')))">{{ __('Cancel invoice') }}</button>
                    </div>
                </form>
            @endif
        @endif
        <div class="mt-3"><a href="{{ route('platform.subscriptions.show', ['billingSubscription' => $invoice->subscription()->withoutGlobalScopes()->value('public_id')]) }}">{{ __('Open the subscription') }}</a></div>
    </div>
</div>
@endsection
