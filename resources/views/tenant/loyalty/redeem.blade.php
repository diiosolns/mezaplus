@extends('layouts.tenant')
@section('title', __('Redeem rewards'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-7">
        <livewire:tenant.loyalty.reward-redeemer />
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Recent reward redemptions') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($redemptions as $redemption)
                    <div class="list-group-item">
                        <div class="d-flex align-items-center gap-2">
                            <span class="font-monospace small">…{{ $redemption->claim->code_suffix }}</span>
                            <span class="small text-truncate @if ($redemption->reversed_at) text-decoration-line-through text-secondary @endif">{{ $redemption->claim->reward->name }}</span>
                        </div>
                        <div class="small text-secondary">
                            {{ $redemption->redeemed_at->setTimezone($tenant->timezone)->format('j M H:i') }} · {{ $redemption->branch->name }} · {{ __('Receipt :receipt', ['receipt' => $redemption->receipt_reference]) }} · {{ $redemption->redeemer?->name ?? '—' }}
                        </div>
                        @if ($redemption->reversed_at)
                            <div class="small text-danger">{{ __('Reversed: :reason', ['reason' => $redemption->reversal_reason]) }}</div>
                        @elseif ($redemption->redeemed_at->gte(now()->subDays($reversalDays)) && app(\App\Services\Access\TenantAccessService::class)->can(auth()->user(), 'loyalty.adjust', branch: $redemption->branch))
                            <details class="mt-1">
                                <summary class="small text-danger">{{ __('Reverse') }}</summary>
                                <form method="POST" action="{{ route('tenant.loyalty.redemptions.reverse', [$tenant, $redemption]) }}" class="d-flex gap-2 mt-1">
                                    @csrf
                                    <label class="visually-hidden" for="reason-{{ $redemption->public_id }}">{{ __('Reason') }}</label>
                                    <input id="reason-{{ $redemption->public_id }}" name="reason" class="form-control form-control-sm" minlength="5" maxlength="255" required placeholder="{{ __('Reason (required)') }}">
                                    <button type="submit" class="btn btn-sm btn-danger">{{ __('Reverse') }}</button>
                                </form>
                                <div class="form-hint">{{ __('The reward is cancelled and the balance goes back to the member.') }}</div>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-secondary small">{{ __('No rewards redeemed yet.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
