@extends('layouts.portal')
@section('title', __('Leave feedback'))
@section('content')
<h1 class="mb-1">{{ __('How was your visit?') }}</h1>
<p class="text-secondary">{{ __('Your feedback goes only to :restaurant. It is never published.', ['restaurant' => $tenant->name]) }}</p>

@if ($error)<div class="alert alert-warning" role="alert">{{ $error }}</div>@endif

<form method="post" action="{{ route('customer.feedback.store', ['restaurant' => $tenant->slug] + $query) }}" class="card" novalidate>
    <input type="hidden" name="form_token" value="{{ $token }}">
    @if ($qr)<input type="hidden" name="qr" value="{{ $qr }}">@endif
    <div class="card-body">
        <fieldset class="mb-3">
            <legend class="form-label">{{ __('Your rating') }} <span class="text-danger" aria-hidden="true">*</span></legend>
            <div class="d-flex gap-1 flex-row-reverse justify-content-end feedback-stars @if ($errorField === 'rating') is-invalid @endif">
                @foreach ([5, 4, 3, 2, 1] as $value)
                    <input type="radio" class="btn-check" name="rating" id="rating-{{ $value }}" value="{{ $value }}" @checked((string) ($old['rating'] ?? '') === (string) $value) required>
                    <label class="btn btn-outline-warning" for="rating-{{ $value }}" title="{{ trans_choice(':count star|:count stars', $value) }}">
                        <span aria-hidden="true">★</span><span class="visually-hidden">{{ trans_choice(':count star|:count stars', $value) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        @if ($branches->count() > 1)
            <div class="mb-3">
                <label class="form-label" for="f-branch">{{ __('Branch') }}</label>
                <select id="f-branch" name="branch" class="form-select @if ($errorField === 'branch') is-invalid @endif">
                    <option value="">{{ __('Not sure / whole restaurant') }}</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->slug }}" @selected(($old['branch'] ?? $branch?->slug) === $b->slug)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>
        @elseif ($branches->count() === 1)
            <input type="hidden" name="branch" value="{{ $branches->first()->slug }}">
        @endif

        <div class="mb-3">
            <label class="form-label" for="f-comment">{{ __('Comment (optional)') }}</label>
            <textarea id="f-comment" name="comment" rows="4" maxlength="{{ $maxComment }}" class="form-control @if ($errorField === 'comment') is-invalid @endif" placeholder="{{ __('What did you like? What could be better?') }}">{{ $old['comment'] ?? '' }}</textarea>
            <div class="form-hint">{{ __('Up to :max characters. Please do not include card numbers or passwords.', ['max' => $maxComment]) }}</div>
        </div>

        @if ($canAskReply)
            <label class="form-check mb-3">
                <input type="checkbox" class="form-check-input" name="wants_reply" value="1" @checked(! empty($old['wants_reply']))>
                <span class="form-check-label">{{ __('E-mail me a reply (to :email)', ['email' => $customer->maskedEmail()]) }}</span>
            </label>
        @elseif ($customer)
            <p class="small text-secondary">{{ __('Replies appear in My account.') }}</p>
        @endif

        <button type="submit" class="btn btn-brand w-100">{{ __('Send feedback') }}</button>
    </div>
</form>
<p class="small text-secondary mt-2">{{ __('Leaving feedback never affects your offers, vouchers or loyalty rewards.') }}</p>
@endsection
