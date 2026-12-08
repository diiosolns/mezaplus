@extends('layouts.tenant')
@section('title', __('Feedback'))
@section('content')
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center gap-2 mb-2">
                    @include('tenant.feedback._stars', ['rating' => $feedback->rating])
                    <span class="badge {{ $feedback->status->badgeClass() }}">{{ $feedback->status->label() }}</span>
                    <span class="ms-auto small text-secondary">{{ $feedback->submitted_at->setTimezone($tenant->timezone)->format('j M Y H:i') }}</span>
                </div>
                @if ($feedback->comment)
                    <p style="white-space: pre-line" class="mb-0">{{ $feedback->comment }}</p>
                @elseif ($feedback->comment_erased_at)
                    <p class="text-secondary fst-italic mb-0">{{ __('The comment was removed (data deletion or retention).') }}</p>
                @else
                    <p class="text-secondary mb-0">{{ __('No comment, rating only.') }}</p>
                @endif
                @if ($feedback->status === \App\Enums\Feedback\FeedbackStatus::Hidden)
                    <div class="alert alert-secondary mt-3 mb-0">{{ __('Hidden as spam by :name', ['name' => $feedback->hiddenBy?->name ?? '—']) }}@if ($feedback->hidden_reason): {{ $feedback->hidden_reason }}@endif</div>
                @endif
            </div>
            @foreach ($feedback->responses as $response)
                <div class="card-body border-top">
                    <div class="small text-secondary mb-1">{{ __('Reply by :name, :time', ['name' => $response->user?->name ?? '—', 'time' => $response->created_at->setTimezone($tenant->timezone)->format('j M H:i')]) }}@if ($response->notified_at) · <i class="ti ti-mail" aria-hidden="true"></i> {{ __('e-mailed') }}@endif</div>
                    <div style="white-space: pre-line">{{ $response->response }}</div>
                </div>
            @endforeach
            @if ($canRespond && $feedback->status !== \App\Enums\Feedback\FeedbackStatus::Hidden)
                <form method="post" action="{{ route('tenant.feedback.respond', [$tenant, $feedback]) }}" class="card-body border-top">
                    @csrf
                    <label class="form-label" for="response">{{ __('Reply') }}</label>
                    <textarea id="response" name="response" rows="4" maxlength="2000" class="form-control @error('response') is-invalid @enderror" required>{{ old('response') }}</textarea>
                    @error('response')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-hint">
                        @if ($feedback->wants_reply)
                            {{ __('The customer asked for a reply by e-mail; it is also shown in their account.') }}
                        @elseif ($feedback->customer_id)
                            {{ __('The reply is shown in the customer\'s account. It is not e-mailed.') }}
                        @else
                            {{ __('This feedback is anonymous: the reply is kept here only.') }}
                        @endif
                    </div>
                    <button type="submit" class="btn btn-primary mt-2">{{ __('Save reply') }}</button>
                </form>
            @endif
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <dl class="mb-0">
                    <dt>{{ __('Branch') }}</dt><dd>{{ $feedback->branch?->name ?? __('Whole restaurant') }}</dd>
                    <dt>{{ __('From') }}</dt>
                    <dd>
                        @if ($feedback->customer && $canViewCustomer)
                            <a href="{{ route('tenant.customers.show', [$tenant, $feedback->customer]) }}">{{ $feedback->customer->displayName() }}</a>
                        @else
                            {{ $feedback->customer_id ? __('Verified customer') : __('Anonymous') }}
                        @endif
                    </dd>
                    <dt>{{ __('Language') }}</dt><dd>{{ strtoupper($feedback->locale) }}</dd>
                </dl>
            </div>
            @if ($canRespond)
                <div class="card-footer d-flex flex-wrap gap-2">
                    @if (in_array($feedback->status, [\App\Enums\Feedback\FeedbackStatus::Hidden, \App\Enums\Feedback\FeedbackStatus::Archived], true))
                        <form method="post" action="{{ route('tenant.feedback.restore', [$tenant, $feedback]) }}">@csrf<button class="btn btn-outline-secondary btn-sm">{{ __('Restore') }}</button></form>
                    @else
                        <form method="post" action="{{ route('tenant.feedback.archive', [$tenant, $feedback]) }}">@csrf<button class="btn btn-outline-secondary btn-sm">{{ __('Archive') }}</button></form>
                        <form method="post" action="{{ route('tenant.feedback.hide', [$tenant, $feedback]) }}" class="d-flex gap-1">
                            @csrf
                            <label class="visually-hidden" for="hide-reason">{{ __('Reason') }}</label>
                            <input id="hide-reason" name="reason" class="form-control form-control-sm" maxlength="255" placeholder="{{ __('Reason (optional)') }}">
                            <button class="btn btn-outline-danger btn-sm text-nowrap">{{ __('Hide as spam') }}</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
        <a href="{{ route('tenant.feedback.index', $tenant) }}" class="btn btn-link mt-2"><i class="ti ti-arrow-left" aria-hidden="true"></i> {{ __('All feedback') }}</a>
    </div>
</div>
@endsection
