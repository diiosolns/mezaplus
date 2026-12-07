@extends('layouts.platform')
@section('title', $tenant->name)
@section('content')
@error('status')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
<div class="row row-cards">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">{{ __('Restaurant details') }}</h2>
                <div class="card-actions"><span class="badge {{ $tenant->status->badgeClass() }}" data-testid="tenant-status">{{ $tenant->status->label() }}</span></div>
            </div>
            <div class="card-body">
                <div class="datagrid">
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Restaurant address') }}</div><div class="datagrid-content"><code>{{ $tenant->slug }}</code></div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Business type') }}</div><div class="datagrid-content">{{ __(\Illuminate\Support\Str::headline($tenant->business_type)) }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Default language') }}</div><div class="datagrid-content">{{ $tenant->locale }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Currency') }}</div><div class="datagrid-content">{{ $tenant->currency }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Time zone') }}</div><div class="datagrid-content">{{ $tenant->timezone }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Registered') }}</div><div class="datagrid-content">{{ \App\Support\DisplayTime::format($tenant->created_at) }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Approved') }}</div><div class="datagrid-content">{{ \App\Support\DisplayTime::format($tenant->approved_at) ?: '—' }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Suspended') }}</div><div class="datagrid-content">{{ \App\Support\DisplayTime::format($tenant->suspended_at) ?: '—' }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Archived') }}</div><div class="datagrid-content">{{ \App\Support\DisplayTime::format($tenant->archived_at) ?: '—' }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Branches') }}</div><div class="datagrid-content">{{ $tenant->branches_count }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Menus') }}</div><div class="datagrid-content">{{ $tenant->menus_count }}</div></div>
                    <div class="datagrid-item"><div class="datagrid-title">{{ __('Members') }}</div><div class="datagrid-content">{{ $tenant->memberships_count }}</div></div>
                </div>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">{{ __('Recent activity') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($activity as $log)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between">
                            <code>{{ $log->action }}</code>
                            <span class="text-secondary small">{{ \App\Support\DisplayTime::format($log->occurred_at) }}</span>
                        </div>
                        @if ($log->metadata)
                            <div class="text-secondary small mt-1">
                                @foreach ($log->metadata as $key => $value)
                                    <span class="me-2">{{ $key }}: {{ is_scalar($value) ? var_export($value, true) : json_encode($value) }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No activity recorded yet.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Owners') }}</h2></div>
            <div class="list-group list-group-flush">
                @foreach ($owners as $owner)
                    <div class="list-group-item">
                        <div>{{ $owner->user->name }}</div>
                        <div class="text-secondary small">{{ $owner->user->email }}</div>
                        @unless ($owner->user->hasVerifiedEmail())<span class="badge bg-yellow-lt mt-1">{{ __('Email not verified') }}</span>@endunless
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">{{ __('Subscription') }}</h2></div>
            <div class="card-body">
                @if ($subscription)
                    @php $subStatus = app(\App\Services\Billing\SubscriptionService::class)->effectiveStatus($subscription); @endphp
                    <div>{{ $subscription->plan->name }} <span class="badge {{ $subStatus->badgeClass() }} ms-1">{{ $subStatus->label() }}</span></div>
                    <div class="text-secondary small">{{ __('Period ends') }}: {{ \App\Support\DisplayTime::format($subscription->ends_at, 'd M Y') }}</div>
                    @can('platform.billing.view')
                        <a class="btn btn-sm btn-outline-primary mt-2" href="{{ route('platform.subscriptions.show', ['billingSubscription' => $subscription->public_id]) }}">{{ __('Open subscription') }}</a>
                    @endcan
                @else
                    <p class="text-secondary mb-0">{{ __('No subscription. Run the billing backfill command.') }}</p>
                @endif
            </div>
        </div>

        @if ($canChangeStatus && $transitions !== [])
            <div class="card mt-3">
                <div class="card-header"><h2 class="card-title">{{ __('Change status') }}</h2></div>
                <div class="card-body">
                    @foreach ($transitions as $target)
                        <form method="POST" action="{{ route('platform.tenants.status', ['tenant' => $tenant->public_id]) }}" class="mb-3"
                              onsubmit="return confirm(@js(__('Are you sure? This change is recorded in the audit log.')))">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $target->value }}">
                            @if (in_array($target, $requiresReason, true))
                                <label class="form-label required" for="reason-{{ $target->value }}">{{ __('Reason') }}</label>
                                <textarea id="reason-{{ $target->value }}" name="reason" rows="2" maxlength="500" class="form-control mb-2 @error('reason') is-invalid @enderror" required>{{ old('status') === $target->value ? old('reason') : '' }}</textarea>
                                @if (old('status') === $target->value)
                                    @error('reason')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                                @endif
                            @endif
                            <button type="submit" class="btn w-100 @if ($target === \App\Enums\Tenancy\TenantStatus::Active) btn-success @elseif ($target === \App\Enums\Tenancy\TenantStatus::Archived) btn-outline-danger @else btn-warning @endif">
                                {{ $target->actionLabel($tenant->status) }}
                            </button>
                        </form>
                    @endforeach
                    @if (in_array(\App\Enums\Tenancy\TenantStatus::Archived, $transitions, true))
                        <p class="text-secondary small mb-0">{{ __('Archiving is final: an archived restaurant cannot be reactivated.') }}</p>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
