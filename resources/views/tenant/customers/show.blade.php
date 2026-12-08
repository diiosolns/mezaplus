@extends('layouts.tenant')
@section('title', $customer->displayName())
@section('content')
@php($erased = $customer->status === \App\Enums\Customer\CustomerStatus::Erased)
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <a href="{{ route('tenant.customers.index', $tenant) }}" class="btn btn-sm btn-ghost-secondary"><i class="ti ti-arrow-left me-1" aria-hidden="true"></i>{{ __('Customers') }}</a>
    <span class="badge {{ $customer->status->badgeClass() }}">{{ $customer->status->label() }}</span>
    <div class="ms-auto d-flex flex-wrap gap-2">
        @if ($canExport && ! $erased)
            <a href="{{ route('tenant.customers.export', [$tenant, $customer]) }}" class="btn btn-outline-secondary"><i class="ti ti-download me-1" aria-hidden="true"></i>{{ __('Download data') }}</a>
        @endif
        @if ($canManage && ! $erased)
            @if ($customer->status === \App\Enums\Customer\CustomerStatus::Blocked)
                <form method="POST" action="{{ route('tenant.customers.unblock', [$tenant, $customer]) }}">@csrf<button type="submit" class="btn btn-outline-success">{{ __('Unblock') }}</button></form>
            @else
                <form method="POST" action="{{ route('tenant.customers.block', [$tenant, $customer]) }}" onsubmit="return confirm(@js(__('Block this customer? They are signed out and cannot claim offers or collect visits.')))">@csrf<button type="submit" class="btn btn-outline-danger">{{ __('Block') }}</button></form>
            @endif
        @endif
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h2 mb-2">{{ $customer->displayName() }}</h2>
                <dl class="row small mb-0">
                    @unless ($erased)
                        <dt class="col-sm-4">{{ __('Phone') }}</dt>
                        <dd class="col-sm-8">{{ ($fullContact ? $customer->phone() : $customer->maskedPhone()) ?? '—' }} @if ($customer->phone_verified_at)<span class="badge bg-green-lt">{{ __('Verified') }}</span>@endif</dd>
                        <dt class="col-sm-4">{{ __('Email') }}</dt>
                        <dd class="col-sm-8 text-break">{{ ($fullContact ? $customer->email() : $customer->maskedEmail()) ?? '—' }} @if ($customer->email_verified_at)<span class="badge bg-green-lt">{{ __('Verified') }}</span>@endif</dd>
                        <dt class="col-sm-4">{{ __('Birthday') }}</dt>
                        <dd class="col-sm-8">{{ $customer->hasBirthday() ? $months[$customer->birth_month].' '.$customer->birth_day : '—' }}</dd>
                    @endunless
                    <dt class="col-sm-4">{{ __('Member since') }}</dt><dd class="col-sm-8">{{ $customer->registered_at->setTimezone($tenant->timezone)->format('j M Y') }}</dd>
                    <dt class="col-sm-4">{{ __('Last active') }}</dt><dd class="col-sm-8">{{ $customer->last_seen_at?->setTimezone($tenant->timezone)->format('j M Y') ?? '—' }}</dd>
                    <dt class="col-sm-4">{{ __('Verified visits') }}</dt><dd class="col-sm-8">{{ $visitCount }}</dd>
                    <dt class="col-sm-4">{{ __('Personal offers') }}</dt><dd class="col-sm-8">{{ $marketing ? __('On') : __('Off') }}</dd>
                    @if ($erased)<dt class="col-sm-4">{{ __('Erased') }}</dt><dd class="col-sm-8">{{ $customer->erased_at->setTimezone($tenant->timezone)->format('j M Y H:i') }}</dd>@endif
                </dl>
                @unless ($fullContact || $erased)
                    <p class="small text-secondary mt-2 mb-0">{{ __('Contact details are partly hidden. Only members who can manage customers see them in full.') }}</p>
                @endunless
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title">{{ __('Visits') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($visits as $visit)
                    <div class="list-group-item">
                        <div class="d-flex align-items-center gap-2">
                            <span>{{ $visit->visited_at->setTimezone($tenant->timezone)->format('j M Y H:i') }}</span>
                            <span class="small text-secondary">{{ $visit->branch->name }} · {{ __('Receipt :receipt', ['receipt' => $visit->receipt_reference]) }} · {{ $visit->source->label() }} · {{ $visit->verifier?->name ?? '—' }}</span>
                            <span class="ms-auto fw-medium text-nowrap @if ($visit->reversed_at) text-decoration-line-through text-secondary @endif">{{ \App\Support\Money::format((string) $visit->purchase_amount) }}</span>
                        </div>
                        @if ($visit->reversed_at)
                            <div class="small text-danger">{{ __('Reversed: :reason', ['reason' => $visit->reversal_reason]) }}</div>
                        @elseif ($canManage && $visit->visited_at->gte(now()->subDays($reversalDays)))
                            @include('tenant.visits._reverse', ['visit' => $visit])
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-center text-secondary py-3">{{ __('No visits at your branches yet.') }}</div>
                @endforelse
            </div>
            @if ($visits->hasPages())<div class="card-footer">{{ $visits->links() }}</div>@endif
        </div>

        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Vouchers') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($vouchers as $voucher)
                    @php($vs = $voucher->effectiveStatus())
                    <div class="list-group-item d-flex align-items-center gap-2">
                        <span class="font-monospace small">{{ $voucher->maskedCode() }}</span>
                        <span class="small text-truncate">{{ $voucher->campaign->title }}</span>
                        <span class="small text-secondary">{{ $voucher->claimed_at->setTimezone($tenant->timezone)->format('j M Y') }}</span>
                        <span class="badge ms-auto {{ $vs->badgeClass() }}">{{ $vs->label() }}</span>
                    </div>
                @empty
                    <div class="list-group-item text-center text-secondary py-3">{{ __('No vouchers claimed while signed in.') }}</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        @foreach ($loyaltyAccounts as $loyaltyAccount)
            <a href="{{ route('tenant.loyalty.accounts.show', [$tenant, $loyaltyAccount]) }}" class="card card-link mb-3 text-reset text-decoration-none">
                <div class="card-body d-flex align-items-center gap-2">
                    <i class="ti ti-award fs-2" aria-hidden="true"></i>
                    <div class="me-auto">
                        <div class="fw-bold">{{ $loyaltyAccount->program->name }}</div>
                        <div class="small text-secondary">{{ __('Member :number · balance :units', ['number' => $loyaltyAccount->displayNumber(), 'units' => $loyaltyAccount->program->unit()->format($loyaltyAccount->balance($loyaltyAccount->program->unit()))]) }}</div>
                    </div>
                </div>
            </a>
        @endforeach
        @if ($canManage && ! $erased)
            <div class="card mb-3">
                <div class="card-header"><h2 class="card-title">{{ __('Edit') }}</h2></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('tenant.customers.update', [$tenant, $customer]) }}">
                        @csrf
                        @method('PATCH')
                        <div class="mb-3">
                            <label class="form-label" for="e-name">{{ __('Name') }}</label>
                            <input id="e-name" name="name" value="{{ old('name', $customer->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="80">
                        </div>
                        <fieldset class="mb-3">
                            <legend class="form-label">{{ __('Birthday') }}</legend>
                            <div class="row g-2">
                                <div class="col-7">
                                    <label class="visually-hidden" for="e-month">{{ __('Month') }}</label>
                                    <select id="e-month" name="birth_month" class="form-select @error('birth_month') is-invalid @enderror">
                                        <option value="">{{ __('None') }}</option>
                                        @foreach ($months as $number => $month)<option value="{{ $number }}" @selected((int) old('birth_month', $customer->birth_month) === $number)>{{ $month }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-5">
                                    <label class="visually-hidden" for="e-day">{{ __('Day') }}</label>
                                    <select id="e-day" name="birth_day" class="form-select">
                                        <option value="">—</option>
                                        @for ($day = 1; $day <= 31; $day++)<option value="{{ $day }}" @selected((int) old('birth_day', $customer->birth_day) === $day)>{{ $day }}</option>@endfor
                                    </select>
                                </div>
                            </div>
                            <div class="form-hint">{{ __('A changed birthday counts for birthday offers only after 30 days.') }}</div>
                        </fieldset>
                        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
                    </form>
                </div>
            </div>
        @endif

        <div class="card mb-3">
            <div class="card-header"><h2 class="card-title">{{ __('Consent history') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($consents as $consent)
                    <div class="list-group-item small">
                        <div class="fw-medium">{{ $consent->consent_type->label() }}</div>
                        <div class="text-secondary">
                            {{ __('Given :date (version :version)', ['date' => $consent->granted_at->setTimezone($tenant->timezone)->format('j M Y'), 'version' => $consent->policy_version]) }}
                            @if ($consent->revoked_at)<br>{{ __('Withdrawn :date', ['date' => $consent->revoked_at->setTimezone($tenant->timezone)->format('j M Y')]) }}@endif
                        </div>
                    </div>
                @empty
                    <div class="list-group-item small text-secondary">{{ __('None.') }}</div>
                @endforelse
            </div>
        </div>

        @if ($canManage && ! $erased)
            <div class="card border-danger">
                <div class="card-header"><h2 class="card-title text-danger">{{ __('Erase personal details') }}</h2></div>
                <div class="card-body">
                    <p class="small text-secondary">{{ __('Use this when the customer asks to be forgotten. Name, phone, email and birthday are removed for good and the customer is signed out. Visits and vouchers stay in your records without the person.') }}</p>
                    <form method="POST" action="{{ route('tenant.customers.erase', [$tenant, $customer]) }}">
                        @csrf
                        <label class="form-check mb-2">
                            <input type="checkbox" name="confirm" value="1" class="form-check-input @error('confirm') is-invalid @enderror" required>
                            <span class="form-check-label">{{ __('I understand this cannot be undone.') }}</span>
                        </label>
                        <button type="submit" class="btn btn-danger">{{ __('Erase') }}</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
