@extends('layouts.platform')
@section('title', __('Settings'))
@section('content')
<div class="mb-3"><a href="{{ route('platform.settings.notifications') }}" class="btn btn-outline-secondary"><i class="ti ti-mail-cog me-1" aria-hidden="true"></i>{{ __('E-mail templates') }}</a></div>
<div class="row row-cards">
    <div class="col-lg-6"><livewire:platform.contact-settings /></div>
    <div class="col-lg-6">
        <form method="POST" action="{{ route('platform.settings.billing') }}" class="card" novalidate>
            @csrf @method('PUT')
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ __('Payment instructions') }}</h2>
                    <p class="card-subtitle">{{ __('Shown to restaurants on their subscription and invoice pages: bank account, mobile money number and what to use as the reference.') }}</p>
                </div>
            </div>
            <div class="card-body">
                <label class="form-label visually-hidden" for="payment_instructions">{{ __('Payment instructions') }}</label>
                <textarea id="payment_instructions" name="payment_instructions" rows="6" maxlength="2000" class="form-control @error('payment_instructions') is-invalid @enderror">{{ old('payment_instructions', $paymentInstructions) }}</textarea>
                @error('payment_instructions')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="card-footer text-end"><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
        </form>
    </div>
</div>
@endsection
