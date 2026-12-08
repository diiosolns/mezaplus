@extends('layouts.tenant')
@section('title', __('Member :number', ['number' => $account->displayNumber()]))
@section('content')
<div class="row row-cards">
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <div class="text-secondary small">{{ __('Member :number', ['number' => $account->displayNumber()]) }}</div>
                <h2 class="mb-1">{{ $account->customer->displayName() }}</h2>
                @can('view', $account->customer)
                    <a href="{{ route('tenant.customers.show', [$tenant, $account->customer]) }}" class="small">{{ __('Customer details') }}</a>
                @endcan
                <div class="display-6 mt-3">{{ $unit->format($account->balance($unit)) }}</div>
                @if ($available !== $account->balance($unit))
                    <div class="small text-secondary">{{ __(':units can be used now; the rest is waiting to expire.', ['units' => $unit->format($available)]) }}</div>
                @endif
                <div class="small text-secondary mt-1">{{ $account->program->name }} · {{ $account->status->value === 'closed' ? __('Closed') : __('Active') }}</div>
            </div>
        </div>

        @if ($canAdjust && $account->status->value === 'active')
            <form method="POST" action="{{ route('tenant.loyalty.adjust', [$tenant, $account]) }}" class="card">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <div class="card-header"><h3 class="card-title">{{ __('Adjust balance') }}</h3></div>
                <div class="card-body">
                    <div class="btn-group w-100 mb-2" role="group" aria-label="{{ __('Direction') }}">
                        <input type="radio" class="btn-check" name="direction" id="d-credit" value="credit" @checked(old('direction', 'credit') === 'credit')>
                        <label class="btn" for="d-credit">{{ __('Add') }}</label>
                        <input type="radio" class="btn-check" name="direction" id="d-debit" value="debit" @checked(old('direction') === 'debit')>
                        <label class="btn" for="d-debit">{{ __('Remove') }}</label>
                    </div>
                    <label class="form-label required" for="adj-units">{{ $unit->label() }}</label>
                    <input id="adj-units" name="units" value="{{ old('units') }}" inputmode="numeric" class="form-control mb-2 @error('units') is-invalid @enderror" required>
                    @error('units')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <label class="form-label required" for="adj-reason">{{ __('Reason') }}</label>
                    <input id="adj-reason" name="reason" value="{{ old('reason') }}" class="form-control @error('reason') is-invalid @enderror" minlength="5" maxlength="255" required>
                    @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @error('idempotency')<div class="alert alert-danger mt-2">{{ $message }}</div>@enderror
                    <div class="form-hint">{{ __('Up to :max at a time. Every adjustment is recorded with your name and reason; the balance never goes below zero.', ['max' => number_format($maxAdjustment)]) }}</div>
                </div>
                <div class="card-footer"><button class="btn btn-primary">{{ __('Save adjustment') }}</button></div>
            </form>
        @endif
    </div>

    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ __('Rewards') }}</h3></div>
            <div class="list-group list-group-flush">
                @forelse ($claims as $claim)
                    <div class="list-group-item">
                        <div class="d-flex align-items-center gap-2">
                            <span class="fw-medium">{{ $claim->reward->name }}</span>
                            <span class="font-monospace small text-secondary">…{{ $claim->code_suffix }}</span>
                            <span class="badge {{ $claim->status->badgeClass() }} ms-auto">{{ $claim->status->label() }}</span>
                        </div>
                        <div class="small text-secondary">
                            {{ __('Claimed :date for :units', ['date' => $claim->claimed_at->setTimezone($tenant->timezone)->format('j M Y H:i'), 'units' => $unit->format($claim->units_spent)]) }}
                            @if ($claim->redemption) · {{ __('used at :branch', ['branch' => $claim->redemption->branch->name]) }} @endif
                            @if ($claim->void_reason) · {{ $claim->void_reason }} @endif
                        </div>
                        @if ($canAdjust && $claim->isUsable())
                            <details class="mt-1">
                                <summary class="small text-danger">{{ __('Cancel and give back') }}</summary>
                                <form method="POST" action="{{ route('tenant.loyalty.claims.void', [$tenant, $claim]) }}" class="d-flex gap-2 mt-1">
                                    @csrf
                                    <label class="visually-hidden" for="void-{{ $claim->public_id }}">{{ __('Reason') }}</label>
                                    <input id="void-{{ $claim->public_id }}" name="reason" class="form-control form-control-sm" minlength="5" maxlength="255" required placeholder="{{ __('Reason (required)') }}">
                                    <button class="btn btn-sm btn-danger">{{ __('Cancel reward') }}</button>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item small text-secondary">{{ __('No rewards claimed yet.') }}</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">{{ __('History') }}</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th class="text-end">{{ __('Change') }}</th><th class="text-end">{{ __('Balance') }}</th><th>{{ __('Details') }}</th></tr></thead>
                    <tbody>
                        @forelse ($transactions as $tx)
                            <tr>
                                <td class="small text-nowrap">{{ $tx->occurred_at->setTimezone($tenant->timezone)->format('j M Y H:i') }}</td>
                                <td>{{ $tx->transaction_type->label() }}</td>
                                <td class="text-end fw-medium {{ $tx->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $tx->amount > 0 ? '+' : '−' }}{{ number_format(abs($tx->amount)) }}</td>
                                <td class="text-end">{{ number_format($tx->balance_after) }}</td>
                                <td class="small text-secondary">{{ collect([$tx->branch?->name, $tx->reason, $tx->creator?->name])->filter()->join(' · ') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-3">{{ __('No activity yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($transactions->hasPages())<div class="card-footer">{{ $transactions->links() }}</div>@endif
        </div>
    </div>
</div>
@endsection
