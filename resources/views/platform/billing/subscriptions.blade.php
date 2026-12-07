@php use App\Support\DisplayTime; @endphp
@extends('layouts.platform')
@section('title', __('Subscriptions'))
@section('content')
@include('platform.billing._tabs')
@if ($pendingPayments > 0)
    <div class="alert alert-info"><a href="{{ route('platform.payments.index') }}">{{ trans_choice('{1} :count payment is waiting for confirmation.|[2,*] :count payments are waiting for confirmation.', $pendingPayments, ['count' => $pendingPayments]) }}</a></div>
@endif
<form method="GET" class="row g-2 mb-3">
    <div class="col-md-5"><input name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('Search restaurant') }}" aria-label="{{ __('Search restaurant') }}" maxlength="100"></div>
    <div class="col-md-3"><select name="status" class="form-select" aria-label="{{ __('Status') }}"><option value="">{{ __('All statuses') }}</option>
        @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
    <div class="col-md-3"><select name="plan" class="form-select" aria-label="{{ __('Plan') }}"><option value="">{{ __('All plans') }}</option>
        @foreach ($plans as $p)<option value="{{ $p->code }}" @selected(($filters['plan'] ?? '') === $p->code)>{{ $p->name }}</option>@endforeach</select></div>
    <div class="col-md-1"><button class="btn btn-outline-primary w-100">{{ __('Filter') }}</button></div>
</form>
<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead><tr><th>{{ __('Restaurant') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Status') }}</th><th>{{ __('Period ends') }}</th><th class="w-1"></th></tr></thead>
            <tbody>
                @forelse ($subscriptions as $sub)
                    <tr>
                        <td>{{ $sub->tenant->name }}<div class="small text-secondary"><code>{{ $sub->tenant->slug }}</code></div></td>
                        <td>{{ $sub->plan->name }}@if ($sub->pendingPlan)<div class="small text-secondary">→ {{ $sub->pendingPlan->name }}</div>@endif</td>
                        <td><span class="badge {{ $sub->status->badgeClass() }}">{{ $sub->status->label() }}</span>
                            @if ($sub->cancel_at_period_end)<span class="badge bg-red-lt ms-1">{{ __('Cancelled') }}</span>@endif</td>
                        <td>{{ DisplayTime::format($sub->ends_at, 'd M Y') }}</td>
                        <td><a href="{{ route('platform.subscriptions.show', ['billingSubscription' => $sub->public_id]) }}" class="btn btn-sm btn-outline-primary">{{ __('Open') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('No subscriptions found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $subscriptions->links() }}</div>
</div>
<p class="text-secondary small mt-2">{{ __('Statuses are updated hourly; access checks always use the current dates.') }}</p>
@endsection
