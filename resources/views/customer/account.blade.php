@extends('layouts.portal')
@section('title', __('My account'))
@section('content')
<div class="d-flex align-items-center mb-2">
    <h1 class="mb-0 me-auto">{{ $customer->name ? __('Hello, :name', ['name' => $customer->name]) : __('My account') }}</h1>
    <form method="post" action="{{ route('customer.logout', ['restaurant' => $tenant->slug] + $query) }}">
        <input type="hidden" name="form_token" value="{{ $tokens['logout'] }}">
        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="ti ti-logout me-1" aria-hidden="true"></i>{{ __('Sign out') }}</button>
    </form>
</div>

@if ($notice)
    <div class="alert alert-success" role="status">{{ $notice }}</div>
@endif
@if ($error)
    <div class="alert alert-warning" role="alert">{{ $error }}</div>
@endif

<div class="card mb-3">
    <div class="card-body text-center">
        <div class="small text-secondary">{{ __('Your visit code') }}</div>
        <div class="display-6 font-monospace fw-bold my-1" aria-live="polite">{{ substr($visitCode, 0, 3) }} {{ substr($visitCode, 3) }}</div>
        <div class="small text-secondary">{{ __('Show this code to the cashier with your receipt so your visit is recorded. It changes every :minutes minutes; reload the page for a new one.', ['minutes' => $visitMinutes]) }}</div>
    </div>
</div>

@if ($loyalty)
    <a href="{{ route('customer.loyalty', ['restaurant' => $tenant->slug] + $query) }}" class="card card-link mb-3 text-reset text-decoration-none" rel="nofollow">
        <div class="card-body d-flex align-items-center gap-2">
            <i class="ti ti-award fs-2" aria-hidden="true"></i>
            <div class="me-auto">
                <div class="fw-bold">{{ $loyalty['name'] }}</div>
                <div class="small text-secondary">{{ $loyalty['balance'] !== null ? __('Your balance: :units', ['units' => $loyalty['balance']]) : __('Join our loyalty programme') }}</div>
            </div>
            <i class="ti ti-chevron-right" aria-hidden="true"></i>
        </div>
    </a>
@endif

@if ($vouchers->isNotEmpty())
    <h2 class="h3">{{ __('My vouchers') }}</h2>
    @foreach ($vouchers as $voucher)
        <a href="{{ route('customer.voucher', ['restaurant' => $tenant->slug, 'voucher' => $voucher->public_id] + $query) }}" class="card card-link mb-2 text-reset text-decoration-none" rel="nofollow">
            <div class="card-body py-2">
                <div class="fw-bold">{{ $voucher->campaign->title }}</div>
                <div class="small text-secondary">{{ __('Valid until :date', ['date' => $voucher->expires_at->setTimezone($tenant->timezone)->translatedFormat('j M Y, H:i')]) }}</div>
            </div>
        </a>
    @endforeach
@endif

@if ($feedback->isNotEmpty())
    <h2 class="h3">{{ __('My feedback') }}</h2>
    @foreach ($feedback as $entry)
        <div class="card mb-2">
            <div class="card-body py-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-warning" aria-label="{{ __(':rating of 5 stars', ['rating' => $entry->rating]) }}">{!! str_repeat('<span aria-hidden="true">★</span>', $entry->rating) !!}</span>
                    <span class="small text-secondary ms-auto">{{ $entry->submitted_at->setTimezone($tenant->timezone)->translatedFormat('j M Y') }}@if ($entry->branch) · {{ $entry->branch->name }}@endif</span>
                </div>
                @if ($entry->comment)<p class="small mb-1 mt-1" style="white-space: pre-line">{{ $entry->comment }}</p>@endif
                @foreach ($entry->responses as $response)
                    <div class="border-start border-3 ps-2 mt-2 small">
                        <div class="fw-bold">{{ __('Reply from :restaurant', ['restaurant' => $tenant->name]) }}</div>
                        <div style="white-space: pre-line">{{ $response->response }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
@endif

<div class="card mb-3">
    <div class="card-header"><h2 class="card-title">{{ __('My details') }}</h2></div>
    <div class="card-body">
        <dl class="row small mb-3">
            @if ($customer->phone())<dt class="col-5">{{ __('Phone') }}</dt><dd class="col-7">{{ $customer->phone() }} <i class="ti ti-circle-check text-green" title="{{ __('Verified') }}" aria-label="{{ __('Verified') }}"></i></dd>@endif
            @if ($customer->email())<dt class="col-5">{{ __('Email') }}</dt><dd class="col-7 text-break">{{ $customer->email() }} <i class="ti ti-circle-check text-green" title="{{ __('Verified') }}" aria-label="{{ __('Verified') }}"></i></dd>@endif
            <dt class="col-5">{{ __('Member since') }}</dt><dd class="col-7">{{ $customer->registered_at->setTimezone($tenant->timezone)->translatedFormat('j M Y') }}</dd>
        </dl>
        <form method="post" action="{{ route('customer.profile', ['restaurant' => $tenant->slug] + $query) }}" novalidate>
            <input type="hidden" name="form_token" value="{{ $tokens['profile'] }}">
            <div class="mb-3">
                <label class="form-label" for="p-name">{{ __('Name') }}</label>
                <input id="p-name" name="name" value="{{ $oldName }}" class="form-control @if ($errorField === 'name') is-invalid @endif" maxlength="80" autocomplete="name">
            </div>
            <fieldset class="mb-3">
                <legend class="form-label">{{ __('Birthday') }}</legend>
                @if ($customer->hasBirthday())
                    <p class="mb-0">{{ $months[$customer->birth_month] }} {{ $customer->birth_day }}</p>
                    <div class="form-hint">{{ __('Saved. Ask the restaurant if it needs correcting.') }}</div>
                @else
                    <div class="row g-2">
                        <div class="col-7">
                            <label class="visually-hidden" for="p-month">{{ __('Month') }}</label>
                            <select id="p-month" name="birth_month" class="form-select @if ($errorField === 'birth_month') is-invalid @endif">
                                <option value="">{{ __('Month') }}</option>
                                @foreach ($months as $number => $month)<option value="{{ $number }}">{{ $month }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="visually-hidden" for="p-day">{{ __('Day') }}</label>
                            <select id="p-day" name="birth_day" class="form-select">
                                <option value="">{{ __('Day') }}</option>
                                @for ($day = 1; $day <= 31; $day++)<option value="{{ $day }}">{{ $day }}</option>@endfor
                            </select>
                        </div>
                    </div>
                    <div class="form-hint">{{ __('Optional, for birthday offers. We do not ask for the year. It can be set once.') }}</div>
                @endif
            </fieldset>
            <button type="submit" class="btn btn-brand">{{ __('Save') }}</button>
        </form>
    </div>
</div>

<div class="card mb-3" id="consent">
    <div class="card-header"><h2 class="card-title">{{ __('Personal offers') }}</h2></div>
    <div class="card-body">
        <p class="small text-secondary">{{ __('Welcome, birthday and returning-customer offers use your account details. Turning them off does not affect your account or your vouchers.') }}</p>
        <p class="small mb-3">
            @if ($marketing)
                {{ __('On since :date (privacy notice version :version).', ['date' => $marketing->granted_at->setTimezone($tenant->timezone)->translatedFormat('j M Y'), 'version' => $marketing->policy_version]) }}
            @else
                {{ __('Off.') }}
            @endif
        </p>
        <form method="post" action="{{ route('customer.consent', ['restaurant' => $tenant->slug] + $query) }}">
            <input type="hidden" name="form_token" value="{{ $tokens['consent'] }}">
            <input type="hidden" name="marketing" value="{{ $marketing ? '0' : '1' }}">
            <button type="submit" class="btn {{ $marketing ? 'btn-outline-secondary' : 'btn-brand' }}">{{ $marketing ? __('Turn off personal offers') : __('Turn on personal offers') }}</button>
        </form>
    </div>
</div>

@if ($visits->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header"><h2 class="card-title">{{ __('Recent visits') }}</h2></div>
        <ul class="list-group list-group-flush">
            @foreach ($visits as $visit)
                <li class="list-group-item d-flex small">
                    <span class="me-auto">{{ $visit->visited_at->setTimezone($tenant->timezone)->translatedFormat('j M Y') }} · {{ $visit->branch->name }}</span>
                    @if ($visit->status === \App\Enums\Customer\CustomerVisitStatus::Reversed)
                        <span class="badge {{ $visit->status->badgeClass() }}">{{ $visit->status->label() }}</span>
                    @else
                        <span>{{ \App\Support\Money::format((string) $visit->purchase_amount) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-3">
    <div class="card-header"><h2 class="card-title">{{ __('My data') }}</h2></div>
    <div class="card-body">
        <p class="small text-secondary">{{ __('Download everything :restaurant keeps about you, or delete your account. Deleting removes your name, phone, email and birthday for good; visits and vouchers stay in the restaurant\'s records without your details.', ['restaurant' => $tenant->name]) }}</p>
        <a href="{{ route('customer.export', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-outline-secondary mb-3" rel="nofollow"><i class="ti ti-download me-1" aria-hidden="true"></i>{{ __('Download my data') }}</a>
        <form method="post" action="{{ route('customer.delete', ['restaurant' => $tenant->slug] + $query) }}">
            <input type="hidden" name="form_token" value="{{ $tokens['delete'] }}">
            <label class="form-check mb-2">
                <input type="checkbox" name="confirm" value="1" class="form-check-input @if ($errorField === 'confirm') is-invalid @endif">
                <span class="form-check-label">{{ __('I understand that my account will be deleted for good.') }}</span>
            </label>
            <button type="submit" class="btn btn-outline-danger"><i class="ti ti-trash me-1" aria-hidden="true"></i>{{ __('Delete my account') }}</button>
        </form>
    </div>
</div>

@include('customer._privacy')
@endsection
