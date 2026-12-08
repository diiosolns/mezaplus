@extends('layouts.tenant')
@section('title', __('Reports'))
@section('content')
@error('export')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
<livewire:tenant.analytics.analytics-dashboard />
<details class="mt-3 small text-secondary">
    <summary>{{ __('How these figures are counted') }}</summary>
    <ul class="mt-2">
        <li>{{ __('A QR scan or a portal session is never a visit. Verified visits are recorded by staff with a receipt.') }}</li>
        <li>{{ __('Money figures are only what staff entered: verified purchase value and discounts given. They are not your total sales.') }}</li>
        <li>{{ __('Reversed visits and redemptions are left out. Figures are recalculated every hour, and again each night for the last three days and for any day with a later correction.') }}</li>
        <li>{{ __('Unique visitors are counted from browsers that allow it; visitors are kept 90 days, so older periods show visitor-days instead.') }}</li>
        <li>{{ __('Rates always show what they are out of, for example "12 of 40 customers".') }}</li>
    </ul>
</details>
@endsection
