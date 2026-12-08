@extends('layouts.tenant')
@section('title', $campaign->name)
@section('content')
@php($s = $campaign->status)
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="{{ route('tenant.campaigns.index', $tenant) }}" class="btn btn-sm btn-ghost-secondary"><i class="ti ti-arrow-left me-1" aria-hidden="true"></i>{{ __('Campaigns') }}</a>
    <span class="badge {{ $s->badgeClass() }}">{{ $s->label() }}</span>
    <div class="ms-auto d-flex flex-wrap gap-2">
        @if (! in_array($s, [\App\Enums\Campaign\CampaignStatus::Ended, \App\Enums\Campaign\CampaignStatus::Archived], true))
            @can('update', $campaign)<a href="{{ route('tenant.campaigns.edit', [$tenant, $campaign]) }}" class="btn btn-outline-secondary"><i class="ti ti-pencil me-1" aria-hidden="true"></i>{{ __('Edit') }}</a>@endcan
        @endif
        @if ($s === \App\Enums\Campaign\CampaignStatus::Draft)
            @can('publish', $campaign)
                <form method="POST" action="{{ route('tenant.campaigns.publish', [$tenant, $campaign]) }}">@csrf<button type="submit" class="btn btn-primary" @disabled($problems !== [])><i class="ti ti-send me-1" aria-hidden="true"></i>{{ __('Publish') }}</button></form>
            @endcan
        @endif
        @can('pause', $campaign)
            @if (in_array($s, [\App\Enums\Campaign\CampaignStatus::Active, \App\Enums\Campaign\CampaignStatus::Scheduled], true))
                <form method="POST" action="{{ route('tenant.campaigns.pause', [$tenant, $campaign]) }}">@csrf<button type="submit" class="btn btn-warning"><i class="ti ti-player-pause me-1" aria-hidden="true"></i>{{ __('Pause') }}</button></form>
            @endif
            @if ($s === \App\Enums\Campaign\CampaignStatus::Paused)
                <form method="POST" action="{{ route('tenant.campaigns.resume', [$tenant, $campaign]) }}">@csrf<button type="submit" class="btn btn-success"><i class="ti ti-player-play me-1" aria-hidden="true"></i>{{ __('Resume') }}</button></form>
            @endif
            @if ($s->isPublished())
                <form method="POST" action="{{ route('tenant.campaigns.end', [$tenant, $campaign]) }}" onsubmit="return confirm(@js(__('End this campaign now? This cannot be undone.')))">@csrf<button type="submit" class="btn btn-outline-danger">{{ __('End now') }}</button></form>
            @endif
        @endcan
        @can('archive', $campaign)
            @if (in_array($s, [\App\Enums\Campaign\CampaignStatus::Draft, \App\Enums\Campaign\CampaignStatus::Ended], true))
                <form method="POST" action="{{ route('tenant.campaigns.archive', [$tenant, $campaign]) }}">@csrf<button type="submit" class="btn btn-outline-secondary">{{ __('Archive') }}</button></form>
            @endif
        @endcan
    </div>
</div>

@if ($problems !== [])
    <div class="alert alert-warning" role="status">
        <div class="fw-medium mb-1">{{ __('Before publishing:') }}</div>
        <ul class="mb-0">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
    </div>
@endif

<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h2 mb-1">{{ $campaign->title }}</h2>
                <p class="h3 mb-2">{{ \App\Support\Campaign\OfferText::reward($campaign) }}</p>
                @if ($campaign->description)<p>{!! nl2br(e($campaign->description)) !!}</p>@endif
                <dl class="row small mb-0">
                    <dt class="col-sm-4">{{ __('Kind of offer') }}</dt><dd class="col-sm-8">{{ $campaign->offer_type->label() }} · {{ $campaign->audience->label() }}</dd>
                    <dt class="col-sm-4">{{ __('Dates') }}</dt><dd class="col-sm-8">{{ $campaign->starts_at?->setTimezone($tenant->timezone)->format('j M Y H:i') ?? __('On publish') }} – {{ $campaign->ends_at?->setTimezone($tenant->timezone)->format('j M Y H:i') ?? '—' }} ({{ $tenant->timezone }})</dd>
                    <dt class="col-sm-4">{{ __('Days and hours') }}</dt><dd class="col-sm-8">{{ \App\Support\Campaign\OfferText::schedule($campaign) ?? __('All day') }}</dd>
                    <dt class="col-sm-4">{{ __('Branches') }}</dt><dd class="col-sm-8">{{ $campaign->branches->pluck('name')->implode(', ') ?: '—' }}</dd>
                    <dt class="col-sm-4">{{ __('Conditions') }}</dt><dd class="col-sm-8">{{ implode(' · ', \App\Support\Campaign\OfferText::conditions($campaign)) ?: __('None') }}</dd>
                    <dt class="col-sm-4">{{ __('Vouchers per customer') }}</dt><dd class="col-sm-8">{{ $campaign->limits?->per_customer_limit ?? __('No limit') }}@if ($campaign->offer_type === \App\Enums\Campaign\OfferType::Birthday) {{ __('(per year)') }}@endif</dd>
                    <dt class="col-sm-4">{{ __('Voucher valid for') }}</dt><dd class="col-sm-8">{{ \App\Support\Campaign\OfferText::validity($campaign->voucher_validity_minutes) }}</dd>
                    <dt class="col-sm-4">{{ __('Priority') }}</dt><dd class="col-sm-8">{{ $campaign->priority }}</dd>
                    @if ($campaign->terms)<dt class="col-sm-4">{{ __('Terms') }}</dt><dd class="col-sm-8">{!! nl2br(e($campaign->terms)) !!}</dd>@endif
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Recent redemptions') }}</h2></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ __('When') }}</th><th>{{ __('Voucher') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Receipt') }}</th><th class="text-end">{{ __('Discount') }}</th><th>{{ __('By') }}</th></tr></thead>
                    <tbody>
                        @forelse ($recent as $redemption)
                            <tr @class(['text-secondary text-decoration-line-through' => $redemption->reversed_at])>
                                <td class="small text-nowrap">{{ $redemption->redeemed_at->setTimezone($tenant->timezone)->format('j M H:i') }}</td>
                                <td class="font-monospace small">{{ $redemption->coupon->maskedCode() }}</td>
                                <td class="small">{{ $redemption->branch->name }}</td>
                                <td class="small">{{ $redemption->receipt_reference }}</td>
                                <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $redemption->discount_amount) }}</td>
                                <td class="small">{{ $redemption->redeemer?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-secondary py-3">{{ __('No redemptions yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <div class="row text-center g-2">
                    <div class="col-4"><div class="h2 mb-0">{{ $campaign->limits?->claimed_count ?? 0 }}</div><div class="small text-secondary">{{ __('Claimed') }}</div></div>
                    <div class="col-4"><div class="h2 mb-0">{{ $campaign->limits?->redeemed_count ?? 0 }}</div><div class="small text-secondary">{{ __('Used') }}</div></div>
                    <div class="col-4"><div class="h2 mb-0">{{ $campaign->limits?->claimsLeft() ?? '∞' }}</div><div class="small text-secondary">{{ __('Left') }}</div></div>
                </div>
                <div class="small text-secondary mt-2">
                    {{ __('Expired: :count', ['count' => $counts['expired'] ?? 0]) }} · {{ __('Cancelled: :count', ['count' => $counts['void'] ?? 0]) }}<br>
                    {{ __('Discounts given: :amount on purchases of :total', ['amount' => \App\Support\Money::format(\App\Support\Money::fromCents(\App\Support\Money::toCents((string) $totals->discount))), 'total' => \App\Support\Money::format(\App\Support\Money::fromCents(\App\Support\Money::toCents((string) $totals->purchases)))]) }}
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title">{{ __('Banner') }}</h2></div>
            <div class="card-body">
                @if ($campaign->banner)
                    <img src="{{ route('tenant.media.show', ['tenant' => $tenant, 'media' => $campaign->banner->public_id]) }}" alt="" class="w-100 rounded mb-2 object-fit-cover" style="aspect-ratio: 16 / 7">
                @else
                    <p class="small text-secondary">{{ __('Optional. At least 800 × 300 pixels; JPEG, PNG or WebP.') }}</p>
                @endif
                @can('update', $campaign)
                    @if (! in_array($s, [\App\Enums\Campaign\CampaignStatus::Ended, \App\Enums\Campaign\CampaignStatus::Archived], true))
                        <form method="POST" action="{{ route('tenant.campaigns.banner.store', [$tenant, $campaign]) }}" enctype="multipart/form-data" class="d-flex gap-2">
                            @csrf
                            <label class="visually-hidden" for="banner">{{ __('Banner image') }}</label>
                            <input id="banner" type="file" name="banner" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm" required>
                            <button type="submit" class="btn btn-sm btn-primary">{{ __('Upload') }}</button>
                        </form>
                        @if ($campaign->banner)
                            <form method="POST" action="{{ route('tenant.campaigns.banner.destroy', [$tenant, $campaign]) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost-danger">{{ __('Remove banner') }}</button></form>
                        @endif
                    @endif
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Sharing') }}</h2></div>
            <div class="card-body small">
                @if ($s->isPublished())
                    <p class="mb-2">{{ __('Public page:') }} <a href="{{ route('customer.offers.show', ['restaurant' => $tenant->slug, 'campaign' => $campaign->public_id]) }}" target="_blank" rel="noopener" class="text-break">{{ route('customer.offers.show', ['restaurant' => $tenant->slug, 'campaign' => $campaign->public_id]) }}</a></p>
                @endif
                @forelse ($qrCodes as $code)
                    <div><i class="ti ti-qrcode" aria-hidden="true"></i> {{ $code->name }} <span class="badge {{ $code->status->badgeClass() }}">{{ $code->status->label() }}</span></div>
                @empty
                    <p class="text-secondary mb-2">{{ __('No QR code opens this offer yet.') }}</p>
                @endforelse
                @if (Route::has('tenant.qr-codes.create'))
                    @can('create', \App\Models\Qr\QrCode::class)<a href="{{ route('tenant.qr-codes.create', $tenant) }}" class="btn btn-sm btn-outline-primary mt-2">{{ __('New QR code') }}</a>@endcan
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
