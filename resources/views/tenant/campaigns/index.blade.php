@extends('layouts.tenant')
@section('title', __('Campaigns'))
@section('content')
<div class="card">
    <div class="card-header">
        <form method="GET" class="d-flex flex-wrap gap-2 w-100">
            <label class="visually-hidden" for="status">{{ __('Status') }}</label>
            <select id="status" name="status" class="form-select w-auto" onchange="this.form.submit()">
                <option value="">{{ __('All except archived') }}</option>
                @foreach (\App\Enums\Campaign\CampaignStatus::cases() as $option)
                    <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->label() }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn btn-outline-secondary">{{ __('Filter') }}</button></noscript>
            @if ($canCreate)<a href="{{ route('tenant.campaigns.create', $tenant) }}" class="btn btn-primary ms-auto"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('New campaign') }}</a>@endif
        </form>
    </div>
    <div class="card-body border-bottom py-2 small text-secondary">
        {{ $limit === null ? __(':used running campaigns (no limit on your plan).', ['used' => $usage]) : __(':used of :limit running campaigns on your plan. Scheduled, active and paused campaigns count; drafts and ended ones do not.', ['used' => $usage, 'limit' => $limit]) }}
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Campaign') }}</th>
                    <th>{{ __('Reward') }}</th>
                    <th>{{ __('Dates') }}</th>
                    <th class="text-end">{{ __('Claimed') }}</th>
                    <th class="text-end">{{ __('Used') }}</th>
                    <th>{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($campaigns as $campaign)
                    <tr>
                        <td>
                            <a href="{{ route('tenant.campaigns.show', [$tenant, $campaign]) }}" class="fw-medium">{{ $campaign->name }}</a>
                            <div class="small text-secondary">{{ $campaign->offer_type->label() }}</div>
                        </td>
                        <td class="small">{{ \App\Support\Campaign\OfferText::reward($campaign) }}</td>
                        <td class="small text-nowrap">
                            {{ $campaign->starts_at?->setTimezone($tenant->timezone)->format('j M') ?? __('On publish') }} – {{ $campaign->ends_at?->setTimezone($tenant->timezone)->format('j M Y') ?? '—' }}
                        </td>
                        <td class="text-end text-nowrap">{{ $campaign->limits?->claimed_count ?? 0 }}@if ($campaign->limits?->max_claims) / {{ $campaign->limits->max_claims }}@endif</td>
                        <td class="text-end">{{ $campaign->limits?->redeemed_count ?? 0 }}</td>
                        <td><span class="badge {{ $campaign->status->badgeClass() }}">{{ $campaign->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('No campaigns yet. Create an offer to bring customers back.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($campaigns->hasPages())<div class="card-footer">{{ $campaigns->links() }}</div>@endif
</div>
@endsection
