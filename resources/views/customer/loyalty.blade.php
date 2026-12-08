@extends('layouts.portal')
@section('title', __('Loyalty'))
@section('content')
@if ($notice)<div class="alert alert-success" role="status">{{ $notice }}</div>@endif
@if ($error)<div class="alert alert-warning" role="alert">{{ $error }}</div>@endif

@if ($program === null)
    <div class="text-center py-4">
        <i class="ti ti-award fs-1 text-secondary" aria-hidden="true"></i>
        <p class="text-secondary mt-2">{{ __('This restaurant has no loyalty programme at the moment.') }}</p>
        <a href="{{ route('customer.restaurant', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-outline-secondary">{{ __('Back to the restaurant') }}</a>
    </div>
@else
    <h1 class="mb-1">{{ $program->name }}</h1>
    @if ($program->description)<p class="text-secondary">{{ $program->description }}</p>@endif
    @if ($paused)<div class="alert alert-info" role="status">{{ __('Earning is paused for now. You can still use your balance for rewards.') }}</div>@endif

    @if ($account)
        <div class="card mb-3 text-center">
            <div class="card-body">
                <p class="small text-secondary mb-1">{{ __('Your balance') }}</p>
                <p class="display-6 fw-bold mb-1">{{ $unit->format($balance) }}</p>
                <p class="small text-secondary mb-2">{{ __('Membership number :number', ['number' => $account->displayNumber()]) }}</p>
                <a href="{{ route('customer.loyalty.account', ['restaurant' => $tenant->slug] + $query) }}" class="btn btn-sm btn-outline-secondary">{{ __('History and my rewards') }}</a>
            </div>
        </div>
    @elseif ($closed)
        <div class="alert alert-secondary" role="status">{{ __('Your membership is closed. Please speak to the restaurant.') }}</div>
    @elseif ($customer)
        <form method="POST" action="{{ route('customer.loyalty.join', ['restaurant' => $tenant->slug] + $query) }}" class="card mb-3">
            <input type="hidden" name="form_token" value="{{ $tokens['join'] }}">
            <div class="card-body text-center">
                <p class="mb-2">{{ __('Join for free and start collecting with your next visit.') }}</p>
                <button type="submit" class="btn btn-brand">{{ __('Join') }}</button>
            </div>
        </form>
    @else
        <div class="card mb-3">
            <div class="card-body text-center">
                <p class="mb-2">{{ __('Sign in with your phone or email to collect and use rewards.') }}</p>
                <a href="{{ route('customer.account', ['restaurant' => $tenant->slug, 'return' => 'loyalty'] + $query) }}" class="btn btn-brand" rel="nofollow">{{ __('Sign in') }}</a>
            </div>
        </div>
    @endif

    <h2 class="h3">{{ __('How to collect') }}</h2>
    <ul class="list-unstyled small mb-3">
        <li><i class="ti ti-check" aria-hidden="true"></i> {{ $program->earningSummary() }}</li>
        @if ($program->min_spend !== null)<li><i class="ti ti-check" aria-hidden="true"></i> {{ __('Minimum spend :amount', ['amount' => \App\Support\Money::format((string) $program->min_spend)]) }}</li>@endif
        @if ($program->welcome_bonus > 0)<li><i class="ti ti-gift" aria-hidden="true"></i> {{ __('Welcome bonus: :units with your first visit', ['units' => $unit->format($program->welcome_bonus)]) }}</li>@endif
        @if ($program->birthday_bonus > 0)<li><i class="ti ti-cake" aria-hidden="true"></i> {{ __('Birthday bonus: :units when you visit in your birthday week', ['units' => $unit->format($program->birthday_bonus)]) }}</li>@endif
        @if ($program->expiry_days)<li><i class="ti ti-clock" aria-hidden="true"></i> {{ trans_choice('Unused :units expire :count day after you earn them|Unused :units expire :count days after you earn them', $program->expiry_days, ['units' => mb_strtolower($unit->label())]) }}</li>@endif
        <li><i class="ti ti-receipt" aria-hidden="true"></i> {{ __('Show your visit code from My account to the cashier when you pay.') }}</li>
        @if ($program->branches->isNotEmpty())<li><i class="ti ti-map-pin" aria-hidden="true"></i> {{ __('At: :branches', ['branches' => $program->branches->pluck('name')->implode(', ')]) }}</li>@endif
    </ul>

    <h2 class="h3" id="rewards">{{ __('Rewards') }}</h2>
    @forelse ($rewards as $reward)
        @php($left = $reward->stockLeft())
        <div class="card mb-2">
            @if ($reward->image)
                <img src="{{ route('customer.media', ['restaurant' => $tenant->slug, 'media' => $reward->image->public_id, 'variant' => 'thumb']) }}" alt="" class="card-img-top object-fit-cover" style="aspect-ratio: 16 / 6" loading="lazy" decoding="async">
            @endif
            <div class="card-body">
                <div class="d-flex align-items-start gap-2">
                    <div class="me-auto">
                        <div class="fw-bold">{{ $reward->name }}</div>
                        <div class="small">{{ $reward->valueSummary() }}</div>
                        @if ($reward->description)<div class="small text-secondary">{{ $reward->description }}</div>@endif
                    </div>
                    <span class="badge bg-brand-lt text-nowrap">{{ $unit->format($reward->required_units) }}</span>
                </div>
                @if ($left === 0)
                    <p class="small text-secondary mt-2 mb-0">{{ __('This reward has run out.') }}</p>
                @elseif ($account)
                    @if ($balance >= $reward->required_units)
                        <form method="POST" action="{{ route('customer.loyalty.claim.store', ['restaurant' => $tenant->slug, 'reward' => $reward->public_id] + $query) }}" class="mt-2"
                              onsubmit="return confirm(@js(__('Use :units for this reward? You get a code valid for :days days.', ['units' => $unit->format($reward->required_units), 'days' => $reward->validity_days])))">
                            <input type="hidden" name="form_token" value="{{ $tokens['claim'] }}">
                            <input type="hidden" name="idempotency_key" value="{{ $claimKey }}">
                            <button type="submit" class="btn btn-brand btn-sm">{{ __('Get this reward') }}</button>
                        </form>
                    @else
                        <p class="small text-secondary mt-2 mb-0">{{ __(':units more to go', ['units' => $unit->format($reward->required_units - $balance)]) }}</p>
                    @endif
                @endif
            </div>
        </div>
    @empty
        <p class="text-secondary">{{ __('Rewards are coming soon.') }}</p>
    @endforelse
@endif
@endsection
