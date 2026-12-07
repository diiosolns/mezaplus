@php
    use App\Support\DisplayTime;
    use App\Support\Money;
@endphp
{{-- Invoice snapshot (ADR-0014): every value comes from the invoice row, never the live plan. --}}
<div class="card">
    <div class="card-body">
        <div class="d-flex justify-content-between flex-wrap mb-4">
            <div>
                <div class="h2 mb-1">{{ __('Invoice') }} {{ $invoice->invoice_number }}</div>
                <span class="badge {{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span>
                <span class="badge bg-secondary-lt ms-1">{{ $invoice->type->label() }}</span>
            </div>
            <dl class="mb-0 text-md-end">
                <dt>{{ __('Billed to') }}</dt><dd>{{ $invoice->tenant->name }}</dd>
                <dt>{{ __('Issued') }}</dt><dd>{{ DisplayTime::format($invoice->issued_at, 'd M Y') }}</dd>
                <dt>{{ __('Due') }}</dt><dd>{{ DisplayTime::format($invoice->due_at, 'd M Y') }}</dd>
                @if ($invoice->paid_at)<dt>{{ __('Paid') }}</dt><dd>{{ DisplayTime::format($invoice->paid_at, 'd M Y') }}</dd>@endif
            </dl>
        </div>
        <div class="table-responsive">
            <table class="table table-transparent">
                <thead><tr><th>{{ __('Description') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($invoice->items as $item)
                        <tr><td>{{ $item->description }}</td><td class="text-end">{{ Money::format((string) $item->amount, $invoice->currency) }}</td></tr>
                    @endforeach
                    <tr><td class="text-end fw-bold">{{ __('Subtotal') }}</td><td class="text-end">{{ Money::format((string) $invoice->subtotal, $invoice->currency) }}</td></tr>
                    <tr><td class="text-end fw-bold">{{ __('Tax (:rate%)', ['rate' => rtrim(rtrim((string) $invoice->tax_rate, '0'), '.') ?: '0']) }}</td><td class="text-end">{{ Money::format((string) $invoice->tax, $invoice->currency) }}</td></tr>
                    <tr><td class="text-end fw-bold">{{ __('Total') }}</td><td class="text-end fw-bold">{{ Money::format((string) $invoice->total, $invoice->currency) }}</td></tr>
                    <tr><td class="text-end">{{ __('Paid') }}</td><td class="text-end">{{ Money::format((string) $invoice->amount_paid, $invoice->currency) }}</td></tr>
                    <tr><td class="text-end fw-bold">{{ __('Balance') }}</td><td class="text-end fw-bold">{{ Money::format($invoice->balance(), $invoice->currency) }}</td></tr>
                </tbody>
            </table>
        </div>
        @if ($invoice->void_reason)
            <p class="text-secondary mb-0">{{ __('Cancelled: :reason', ['reason' => $invoice->void_reason]) }}</p>
        @endif
    </div>
</div>

<div class="card mt-3">
    <div class="card-header"><h2 class="card-title">{{ __('Payments') }}</h2></div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Method') }}</th><th>{{ __('Reference') }}</th><th class="text-end">{{ __('Amount') }}</th><th>{{ __('Status') }}</th>@isset($paymentActions)<th class="w-1"></th>@endisset</tr></thead>
            <tbody>
                @forelse ($invoice->payments->sortByDesc('id') as $payment)
                    <tr>
                        <td>{{ DisplayTime::format($payment->paid_at ?? $payment->created_at, 'd M Y') }}</td>
                        <td>{{ $payment->method->label() }}</td>
                        <td><code>{{ $payment->reference }}</code></td>
                        <td class="text-end">{{ Money::format((string) $payment->amount, $payment->currency) }}</td>
                        <td><span class="badge {{ $payment->status->badgeClass() }}">{{ $payment->status->label() }}</span>
                            @if ($payment->rejection_reason)<div class="small text-secondary">{{ $payment->rejection_reason }}</div>@endif</td>
                        @isset($paymentActions)<td>{{ $paymentActions($payment) }}</td>@endisset
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('No payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
