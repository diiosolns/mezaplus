@extends('layouts.tenant')
@section('title', __('Vouchers'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-7">
        <livewire:tenant.campaign.coupon-validator />
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Recent redemptions') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($redemptions as $redemption)
                    <div class="list-group-item">
                        <div class="d-flex align-items-center gap-2">
                            <span class="font-monospace small">{{ $redemption->coupon->maskedCode() }}</span>
                            <span class="small text-secondary text-truncate">{{ $redemption->campaign->name }}</span>
                            <span class="ms-auto fw-medium text-nowrap @if ($redemption->reversed_at) text-decoration-line-through text-secondary @endif">−{{ \App\Support\Money::format((string) $redemption->discount_amount) }}</span>
                        </div>
                        <div class="small text-secondary">
                            {{ $redemption->redeemed_at->setTimezone($tenant->timezone)->format('j M H:i') }} · {{ $redemption->branch->name }} · {{ __('Receipt :receipt', ['receipt' => $redemption->receipt_reference]) }} · {{ $redemption->redeemer?->name ?? '—' }}
                        </div>
                        @if ($redemption->reversed_at)
                            <div class="small text-danger">{{ __('Reversed: :reason', ['reason' => $redemption->reversal?->reason]) }}</div>
                        @elseif ($redemption->redeemed_at->gte(now()->subDays($reversalDays)) && app(\App\Services\Access\TenantAccessService::class)->can(auth()->user(), 'coupons.reverse', branch: $redemption->branch))
                            <details class="mt-1">
                                <summary class="small text-danger">{{ __('Reverse') }}</summary>
                                <form method="POST" action="{{ route('tenant.coupons.reverse', [$tenant, $redemption]) }}" class="d-flex gap-2 mt-1">
                                    @csrf
                                    <label class="visually-hidden" for="reason-{{ $redemption->public_id }}">{{ __('Reason') }}</label>
                                    <input id="reason-{{ $redemption->public_id }}" name="reason" class="form-control form-control-sm" minlength="5" maxlength="255" required placeholder="{{ __('Reason (required)') }}">
                                    <button type="submit" class="btn btn-sm btn-danger">{{ __('Reverse') }}</button>
                                </form>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-secondary small">{{ __('No redemptions yet.') }}</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title me-auto">{{ __('Vouchers') }}</h2>
                <form method="GET" class="d-flex gap-2">
                    <label class="visually-hidden" for="status">{{ __('Status') }}</label>
                    <select id="status" name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">{{ __('All') }}</option>
                        @foreach (\App\Enums\Campaign\CouponStatus::cases() as $option)
                            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('Filter') }}</button></noscript>
                </form>
            </div>
            <div class="card-body border-bottom py-2 small text-secondary">{{ __('Only the last four characters of each code are shown. Customers keep the full code on their phone.') }}</div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ __('Voucher') }}</th><th>{{ __('Offer') }}</th><th>{{ __('Claimed') }}</th><th>{{ __('Valid until') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @forelse ($vouchers as $voucher)
                            @php($vs = $voucher->effectiveStatus())
                            <tr>
                                <td class="font-monospace small">{{ $voucher->maskedCode() }}</td>
                                <td class="small">{{ $voucher->campaign->name }}</td>
                                <td class="small text-nowrap">{{ $voucher->claimed_at->setTimezone($tenant->timezone)->format('j M H:i') }}</td>
                                <td class="small text-nowrap">{{ $voucher->expires_at->setTimezone($tenant->timezone)->format('j M H:i') }}</td>
                                <td><span class="badge {{ $vs->badgeClass() }}">{{ $vs->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-3">{{ __('No vouchers yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($vouchers->hasPages())<div class="card-footer">{{ $vouchers->links() }}</div>@endif
        </div>
    </div>
</div>
@endsection
