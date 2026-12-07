@php use App\Support\DisplayTime; use App\Support\Money; @endphp
@extends('layouts.platform')
@section('title', __('Invoices'))
@section('content')
@include('platform.billing._tabs')
<form method="GET" class="row g-2 mb-3">
    <div class="col-md-7"><input name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('Invoice number or restaurant') }}" aria-label="{{ __('Search') }}" maxlength="100"></div>
    <div class="col-md-3"><select name="status" class="form-select" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option>
        @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
    <div class="col-md-2"><button class="btn btn-outline-primary w-100">{{ __('Filter') }}</button></div>
</form>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Restaurant') }}</th><th>{{ __('Issued') }}</th><th>{{ __('Due') }}</th><th class="text-end">{{ __('Total') }}</th><th class="text-end">{{ __('Balance') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
                @forelse ($invoices as $invoice)
                    <tr>
                        <td><a href="{{ route('platform.invoices.show', ['billingInvoice' => $invoice->public_id]) }}">{{ $invoice->invoice_number }}</a><div class="small text-secondary">{{ $invoice->type->label() }}</div></td>
                        <td>{{ $invoice->tenant->name }}</td>
                        <td>{{ DisplayTime::format($invoice->issued_at, 'd M Y') }}</td>
                        <td>{{ DisplayTime::format($invoice->due_at, 'd M Y') }}</td>
                        <td class="text-end">{{ Money::format((string) $invoice->total, $invoice->currency) }}</td>
                        <td class="text-end">{{ $invoice->isOpen() ? Money::format($invoice->balance(), $invoice->currency) : '—' }}</td>
                        <td><span class="badge {{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">{{ __('No invoices found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $invoices->links() }}</div>
</div>
@endsection
