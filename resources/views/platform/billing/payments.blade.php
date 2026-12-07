@php use App\Enums\Billing\PaymentStatus; use App\Support\DisplayTime; use App\Support\Money; @endphp
@extends('layouts.platform')
@section('title', __('Payments'))
@section('content')
@include('platform.billing._tabs')
<form method="GET" class="row g-2 mb-3">
    <div class="col-md-4"><select name="status" class="form-select" aria-label="{{ __('Status') }}" onchange="this.form.submit()">
        @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
</form>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Restaurant') }}</th><th>{{ __('Invoice') }}</th><th>{{ __('Method') }}</th><th>{{ __('Reference') }}</th><th class="text-end">{{ __('Amount') }}</th><th>{{ __('Submitted') }}</th>@if ($canManage && $status === PaymentStatus::Pending->value)<th>{{ __('Actions') }}</th>@endif</tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $payment->tenant->name }}</td>
                        <td><a href="{{ route('platform.invoices.show', ['billingInvoice' => $payment->invoice->public_id]) }}">{{ $payment->invoice->invoice_number }}</a></td>
                        <td>{{ $payment->method->label() }}</td>
                        <td><code>{{ $payment->reference }}</code>@if ($payment->notes)<div class="small text-secondary">{{ $payment->notes }}</div>@endif</td>
                        <td class="text-end">{{ Money::format((string) $payment->amount, $payment->currency) }}</td>
                        <td>{{ DisplayTime::format($payment->created_at) }}<div class="small text-secondary">{{ $payment->submitter?->name }}</div></td>
                        @if ($canManage && $status === PaymentStatus::Pending->value)
                            <td>
                                <form method="POST" action="{{ route('platform.payments.confirm', ['billingPayment' => $payment->public_id]) }}" class="d-inline">@csrf
                                    <button class="btn btn-sm btn-success" onclick="return confirm(@js(__('Confirm this payment? Check the statement first.')))">{{ __('Confirm') }}</button>
                                </form>
                                <form method="POST" action="{{ route('platform.payments.reject', ['billingPayment' => $payment->public_id]) }}" class="d-flex gap-1 mt-1">@csrf
                                    <input name="reason" class="form-control form-control-sm" placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}" required minlength="3" maxlength="255">
                                    <button class="btn btn-sm btn-outline-danger">{{ __('Reject') }}</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">{{ __('No payments found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $payments->links() }}</div>
</div>
@endsection
