@extends('layouts.tenant')
@section('title', __('Loyalty'))
@section('content')
@php($access = app(\App\Services\Access\TenantAccessService::class))
<div class="row row-cards">
    <div class="col-12 d-flex flex-wrap gap-2">
        @if ($access->can(auth()->user(), 'loyalty.award'))
            <a href="{{ route('tenant.loyalty.award.page', $tenant) }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>{{ __('Award points or stamps') }}</a>
        @endif
        @if ($access->can(auth()->user(), 'loyalty.redeem'))
            <a href="{{ route('tenant.loyalty.redeem.page', $tenant) }}" class="btn btn-outline-primary"><i class="ti ti-gift me-1" aria-hidden="true"></i>{{ __('Redeem a reward') }}</a>
        @endif
    </div>

    @if ($program === null)
        <div class="col-12">
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="ti ti-award fs-1 text-secondary" aria-hidden="true"></i>
                    <h2 class="mt-2">{{ __('No loyalty programme yet') }}</h2>
                    <p class="text-secondary">{{ __('Reward regular customers with points for what they spend or stamps for each visit.') }}</p>
                    @if ($canConfigure)
                        <a href="{{ route('tenant.loyalty.programs.create', $tenant) }}" class="btn btn-primary">{{ __('Create a programme') }}</a>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title me-auto">{{ $program->name }}</h2>
                    <span class="badge {{ $program->status->badgeClass() }}">{{ $program->status->label() }}</span>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">{{ __('Earning') }}</dt><dd class="col-7">{{ $program->earningSummary() }}</dd>
                        <dt class="col-5">{{ __('Minimum spend') }}</dt><dd class="col-7">{{ $program->min_spend !== null ? \App\Support\Money::format((string) $program->min_spend) : __('None') }}</dd>
                        <dt class="col-5">{{ __('Welcome bonus') }}</dt><dd class="col-7">{{ $program->welcome_bonus > 0 ? $program->unit()->format($program->welcome_bonus) : __('None') }}</dd>
                        <dt class="col-5">{{ __('Birthday bonus') }}</dt><dd class="col-7">{{ $program->birthday_bonus > 0 ? $program->unit()->format($program->birthday_bonus) : __('None') }}</dd>
                        <dt class="col-5">{{ __('Expiry') }}</dt><dd class="col-7">{{ $program->expiry_days ? trans_choice(':count day after earning|:count days after earning', $program->expiry_days) : __('Never') }}</dd>
                        <dt class="col-5">{{ __('Branches') }}</dt><dd class="col-7">{{ $program->branches->pluck('name')->join(', ') ?: '—' }}</dd>
                        <dt class="col-5">{{ __('Members') }}</dt><dd class="col-7">{{ number_format($members) }}</dd>
                        <dt class="col-5">{{ __('Unspent balance') }}</dt><dd class="col-7">{{ $program->unit()->format($outstanding) }}</dd>
                        <dt class="col-5">{{ __('Rewards ready to use') }}</dt><dd class="col-7">{{ number_format($issued) }}</dd>
                    </dl>
                </div>
                @if ($canConfigure)
                    <div class="card-footer d-flex flex-wrap gap-2">
                        <a href="{{ route('tenant.loyalty.programs.edit', [$tenant, $program]) }}" class="btn btn-sm">{{ __('Edit') }}</a>
                        @if ($program->status === \App\Enums\Loyalty\ProgramStatus::Draft)
                            <form method="POST" action="{{ route('tenant.loyalty.programs.activate', [$tenant, $program]) }}">@csrf<button class="btn btn-sm btn-success">{{ __('Start programme') }}</button></form>
                        @elseif ($program->status === \App\Enums\Loyalty\ProgramStatus::Active)
                            <form method="POST" action="{{ route('tenant.loyalty.programs.pause', [$tenant, $program]) }}">@csrf<button class="btn btn-sm btn-warning">{{ __('Pause') }}</button></form>
                        @elseif ($program->status === \App\Enums\Loyalty\ProgramStatus::Paused)
                            <form method="POST" action="{{ route('tenant.loyalty.programs.resume', [$tenant, $program]) }}">@csrf<button class="btn btn-sm btn-success">{{ __('Resume') }}</button></form>
                        @endif
                        <form method="POST" action="{{ route('tenant.loyalty.programs.archive', [$tenant, $program]) }}" onsubmit="return confirm(@js(__('Archive this programme? Nobody can earn or claim any more; balances stay on record and issued rewards can still be used until they expire.')))">
                            @csrf<button class="btn btn-sm btn-outline-danger">{{ __('Archive') }}</button>
                        </form>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title me-auto">{{ __('Rewards') }}</h2>
                    @if ($canConfigure)
                        <a href="{{ route('tenant.loyalty.rewards.create', [$tenant, $program]) }}" class="btn btn-sm btn-primary">{{ __('Add reward') }}</a>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>{{ __('Reward') }}</th><th>{{ __('Costs') }}</th><th>{{ __('Claimed') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($program->rewards as $reward)
                                <tr>
                                    <td><div class="fw-medium">{{ $reward->name }}</div><div class="small text-secondary">{{ $reward->valueSummary() }}</div></td>
                                    <td class="text-nowrap">{{ $program->unit()->format($reward->required_units) }}</td>
                                    <td class="small">{{ $reward->stock_limit !== null ? __(':claimed of :limit', ['claimed' => $reward->claimed_count, 'limit' => $reward->stock_limit]) : $reward->claimed_count }}</td>
                                    <td><span class="badge {{ $reward->status->badgeClass() }}">{{ $reward->status->label() }}</span></td>
                                    <td class="text-end">
                                        @if ($canConfigure)
                                            <a href="{{ route('tenant.loyalty.rewards.edit', [$tenant, $reward]) }}" class="btn btn-sm btn-link">{{ __('Edit') }}</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-3">{{ __('No rewards yet. Add at least one so members have something to collect for.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title me-auto">{{ __('Members') }}</h2>
                    <form method="GET" class="d-flex gap-2">
                        <label class="visually-hidden" for="number">{{ __('Membership number') }}</label>
                        <input id="number" name="number" value="{{ request('number') }}" class="form-control form-control-sm" inputmode="numeric" maxlength="12" placeholder="{{ __('Membership number') }}">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('Find') }}</button>
                    </form>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>{{ __('Member') }}</th><th>{{ __('Number') }}</th><th>{{ __('Balance') }}</th><th>{{ __('Last activity') }}</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($accounts as $account)
                                <tr>
                                    <td>{{ $account->customer->displayName() }} @if ($account->status->value === 'closed')<span class="badge bg-secondary-lt">{{ __('Closed') }}</span>@endif</td>
                                    <td class="font-monospace small">{{ $account->displayNumber() }}</td>
                                    <td>{{ $program->unit()->format($account->balance($program->unit())) }}</td>
                                    <td class="small text-nowrap">{{ $account->last_activity_at?->setTimezone($tenant->timezone)->format('j M Y') }}</td>
                                    <td class="text-end"><a href="{{ route('tenant.loyalty.accounts.show', [$tenant, $account]) }}" class="btn btn-sm btn-link">{{ __('Open') }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-3">{{ __('No members yet. Customers join with their first earning or from the restaurant page.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($accounts->hasPages())<div class="card-footer">{{ $accounts->links() }}</div>@endif
            </div>
        </div>
    @endif

    @if ($archived->isNotEmpty())
        <div class="col-12">
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ __('Archived programmes') }}</h2></div>
                <div class="list-group list-group-flush">
                    @foreach ($archived as $old)
                        <div class="list-group-item small">{{ $old->name }} · {{ $old->program_type->label() }} · {{ __('archived :date', ['date' => $old->archived_at?->setTimezone($tenant->timezone)->format('j M Y')]) }}</div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
