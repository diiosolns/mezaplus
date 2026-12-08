@extends('layouts.tenant')
@section('title', __('Feedback'))
@section('content')
<div class="row row-cards mb-3">
    @include('tenant.reports._tile', ['label' => __('New'), 'value' => number_format($newCount)])
    @include('tenant.reports._tile', ['label' => __('Average rating (30 days)'), 'value' => $average !== null ? number_format((float) $average, 1).' / 5' : '—'])
    <div class="col-12 col-md-4 col-xl-6 d-flex align-items-center justify-content-md-end gap-2">
        @if ($canManageLinks)
            <a href="{{ route('tenant.feedback.links.index', $tenant) }}" class="btn btn-outline-secondary"><i class="ti ti-link me-1" aria-hidden="true"></i>{{ __('Review links and settings') }} <span class="badge bg-secondary-lt ms-1">{{ $linkCount }}</span></a>
        @endif
        @can('qr_codes.create')
            <a href="{{ route('tenant.qr-codes.create', $tenant) }}?type=feedback" class="btn btn-outline-secondary"><i class="ti ti-qrcode me-1" aria-hidden="true"></i>{{ __('Feedback QR code') }}</a>
        @endcan
    </div>
</div>

<div class="card">
    <form method="get" class="card-body border-bottom py-3">
        <div class="row g-2">
            <div class="col-md-4">
                <label class="visually-hidden" for="f-status">{{ __('Status') }}</label>
                <select id="f-status" name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">{{ __('New, read and responded') }}</option>
                    @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="visually-hidden" for="f-rating">{{ __('Rating') }}</label>
                <select id="f-rating" name="rating" class="form-select" onchange="this.form.submit()">
                    <option value="">{{ __('Any rating') }}</option>
                    @foreach ([5, 4, 3, 2, 1] as $r)<option value="{{ $r }}" @selected((string) request('rating') === (string) $r)>{{ trans_choice(':count star|:count stars', $r) }}</option>@endforeach
                </select>
            </div>
            @if ($branches->count() > 1)
                <div class="col-md-4">
                    <label class="visually-hidden" for="f-branch">{{ __('Branch') }}</label>
                    <select id="f-branch" name="branch" class="form-select" onchange="this.form.submit()">
                        <option value="">{{ __('All branches') }}</option>
                        @foreach ($branches as $b)<option value="{{ $b->public_id }}" @selected(request('branch') === $b->public_id)>{{ $b->name }}</option>@endforeach
                    </select>
                </div>
            @endif
        </div>
        <noscript><button type="submit" class="btn btn-sm mt-2">{{ __('Filter') }}</button></noscript>
    </form>
    <div class="list-group list-group-flush">
        @forelse ($feedback as $entry)
            <a href="{{ route('tenant.feedback.show', [$tenant, $entry]) }}" class="list-group-item list-group-item-action">
                <div class="d-flex align-items-center gap-2">
                    @include('tenant.feedback._stars', ['rating' => $entry->rating])
                    <span class="badge {{ $entry->status->badgeClass() }}">{{ $entry->status->label() }}</span>
                    @if ($entry->wants_reply)<span class="badge bg-blue-lt"><i class="ti ti-mail" aria-hidden="true"></i> {{ __('Wants a reply') }}</span>@endif
                    <span class="ms-auto small text-secondary text-nowrap">{{ $entry->submitted_at->setTimezone($tenant->timezone)->format('j M H:i') }}</span>
                </div>
                <div class="small text-secondary">{{ $entry->branch?->name ?? __('Whole restaurant') }} · {{ $entry->customer_id ? __('Verified customer') : __('Anonymous') }}</div>
                @if ($entry->comment)<div class="text-truncate">{{ $entry->comment }}</div>@elseif ($entry->comment_erased_at)<div class="small text-secondary fst-italic">{{ __('Comment removed') }}</div>@endif
            </a>
        @empty
            <div class="list-group-item text-center text-secondary py-4">{{ __('No feedback yet. Put a feedback QR code on tables or receipts to invite it.') }}</div>
        @endforelse
    </div>
    @if ($feedback->hasPages())<div class="card-footer">{{ $feedback->links() }}</div>@endif
</div>
<p class="small text-secondary mt-2">{{ __('Feedback is private to your restaurant. Never offer rewards for reviews or ask only happy customers to review you: review links are shown to everyone.') }}</p>
@endsection
