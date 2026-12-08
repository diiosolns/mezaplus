@extends('layouts.tenant')
@section('title', __('Customers'))
@section('content')
<p class="text-secondary">{{ __('Customers who confirmed their phone number or email on your restaurant page. Only your restaurant can see them.') }}</p>
<livewire:tenant.customer.customer-table />
@endsection
