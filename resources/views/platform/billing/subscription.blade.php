@php use App\Support\DisplayTime; use App\Support\Money; @endphp
@extends('layouts.platform')
@section('title', __('Subscription: :restaurant', ['restaurant' => $subscription->tenant->name]))
@section('content')
@include('platform.billing._tabs')
<div class="row row-cards">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="h2 mb-0 me-2">{{ $subscription->plan->name }}</div>
                    <span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span>
                </div>
                <dl class="mb-0">
                    <dt>{{ __('Restaurant') }}</dt><dd><a href="{{ route('platform.tenants.show', ['tenant' => $subscription->tenant->public_id]) }}">{{ $subscription->tenant->name }}</a></dd>
                    <dt>{{ __('Price') }}</dt><dd>{{ Money::format((string) $subscription->price, $subscription->currency) }} / {{ __('month') }}</dd>
                    <dt>{{ __('Trial') }}</dt><dd>{{ $subscription->is_trial ? __('Yes') : __('No') }}</dd>
                    <dt>{{ __('Period') }}</dt><dd>{{ DisplayTime::format($subscription->starts_at, 'd M Y') }} – {{ DisplayTime::format($subscription->ends_at, 'd M Y') }}</dd>
                    <dt>{{ __('Grace ends') }}</dt><dd>{{ DisplayTime::format($subscription->grace_ends_at, 'd M Y') }}</dd>
                    @if ($subscription->cancel_at_period_end)<dt>{{ __('Cancelled') }}</dt><dd>{{ DisplayTime::format($subscription->cancelled_at) }}</dd>@endif
                    @if ($subscription->pendingPlan)<dt>{{ __('Scheduled change') }}</dt><dd>{{ __('Changes to :plan on :date', ['plan' => $subscription->pendingPlan->name, 'date' => DisplayTime::format($subscription->pending_plan_starts_at, 'd M Y')]) }}</dd>@endif
                </dl>
            </div>
        </div>
        @if ($canManage)
            <div class="card mt-3">
                <div class="card-header"><h2 class="card-title">{{ __('Actions') }}</h2></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('platform.subscriptions.renewal', ['billingSubscription' => $subscription->public_id]) }}" class="mb-3">@csrf
                        <button class="btn btn-outline-primary w-100">{{ __('Open or issue the renewal invoice') }}</button>
                    </form>
                    <form method="POST" action="{{ route('platform.subscriptions.extend', ['billingSubscription' => $subscription->public_id]) }}" class="mb-3">@csrf
                        <label class="form-label" for="days">{{ __('Extend by days (no invoice)') }}</label>
                        <div class="input-group">
                            <input id="days" name="days" type="number" min="1" max="365" class="form-control @error('days') is-invalid @enderror" value="{{ old('days', 7) }}" required>
                            <button class="btn btn-outline-primary">{{ __('Extend') }}</button>
                        </div>
                        @error('days')<div class="text-danger small">{{ $message }}</div>@enderror
                    </form>
                    <form method="POST" action="{{ route('platform.subscriptions.plan', ['billingSubscription' => $subscription->public_id]) }}">@csrf
                        <label class="form-label" for="plan">{{ __('Change plan now (no invoice)') }}</label>
                        <div class="input-group">
                            <select id="plan" name="plan" class="form-select">
                                @foreach ($plans as $p)<option value="{{ $p->code }}" @selected($p->id === $subscription->plan_id)>{{ $p->name }}</option>@endforeach
                            </select>
                            <button class="btn btn-outline-primary" onclick="return confirm(@js(__('Change the plan immediately without an invoice?')))">{{ __('Change') }}</button>
                        </div>
                        @error('plan')<div class="text-danger small">{{ $message }}</div>@enderror
                    </form>
                </div>
            </div>
        @endif
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Invoices') }}</h2></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Issued') }}</th><th>{{ __('Plan') }}</th><th class="text-end">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            <tr>
                                <td><a href="{{ route('platform.invoices.show', ['billingInvoice' => $invoice->public_id]) }}">{{ $invoice->invoice_number }}</a></td>
                                <td>{{ DisplayTime::format($invoice->issued_at, 'd M Y') }}</td>
                                <td>{{ $invoice->plan_name }}</td>
                                <td class="text-end">{{ Money::format((string) $invoice->total, $invoice->currency) }}</td>
                                <td><span class="badge {{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('No invoices yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
