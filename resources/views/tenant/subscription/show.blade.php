@php
    use App\Enums\Billing\SubscriptionStatus;
    use App\Support\DisplayTime;
    use App\Support\Money;
    $featureNames = collect(config('features.catalog'))->map(fn ($f) => $f['name']);
@endphp
@extends('layouts.tenant')
@section('title', __('Subscription'))
@section('content')
@error('subscription')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

<div class="row row-cards">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Current plan') }}</h2></div>
            <div class="card-body">
                @if ($subscription === null)
                    <p class="mb-0">{{ __('This restaurant has no subscription yet. Contact MezaPlus support.') }}</p>
                @else
                    <div class="d-flex align-items-center mb-3">
                        <div class="h2 mb-0 me-2">{{ $subscription->plan->name }}</div>
                        <span class="badge {{ $status->badgeClass() }}">{{ $status->label() }}</span>
                    </div>
                    <dl class="mb-0">
                        <dt>{{ __('Price') }}</dt>
                        <dd>{{ Money::format((string) $subscription->price, $subscription->currency) }} / {{ __('month') }}</dd>
                        @if ($status === SubscriptionStatus::Trialing)
                            <dt>{{ __('Trial ends') }}</dt><dd>{{ DisplayTime::format($subscription->trial_ends_at, 'd M Y') }}</dd>
                        @elseif ($status === SubscriptionStatus::Active)
                            <dt>{{ $subscription->cancel_at_period_end ? __('Ends') : __('Renews') }}</dt><dd>{{ DisplayTime::format($subscription->ends_at, 'd M Y') }}</dd>
                        @elseif ($status === SubscriptionStatus::Grace)
                            <dt>{{ __('Period ended') }}</dt><dd>{{ DisplayTime::format($subscription->ends_at, 'd M Y') }}</dd>
                            <dt>{{ __('Access restricted from') }}</dt><dd>{{ DisplayTime::format($subscription->grace_ends_at, 'd M Y') }}</dd>
                        @else
                            <dt>{{ __('Ended') }}</dt><dd>{{ DisplayTime::format($subscription->cancel_at_period_end ? $subscription->ends_at : $subscription->grace_ends_at, 'd M Y') }}</dd>
                        @endif
                        @if ($subscription->pendingPlan)
                            <dt>{{ __('Scheduled change') }}</dt>
                            <dd>{{ __('Changes to :plan on :date', ['plan' => $subscription->pendingPlan->name, 'date' => DisplayTime::format($subscription->pending_plan_starts_at, 'd M Y')]) }}</dd>
                        @endif
                    </dl>
                @endif
            </div>
            @if ($subscription !== null && $canManage)
                <div class="card-footer d-flex flex-wrap gap-2">
                    @if ($openInvoice)
                        <a class="btn btn-primary" href="{{ route('tenant.subscription.invoice', ['tenant' => $tenant, 'invoice' => $openInvoice]) }}">{{ __('Pay invoice :number', ['number' => $openInvoice->invoice_number]) }}</a>
                    @else
                        <form method="POST" action="{{ route('tenant.subscription.renew', $tenant) }}">@csrf
                            <button type="submit" class="btn btn-primary">{{ $status === SubscriptionStatus::Restricted ? __('Renew now') : __('Pay in advance') }}</button>
                        </form>
                    @endif
                    @if ($subscription->cancel_at_period_end && $status !== SubscriptionStatus::Restricted)
                        <form method="POST" action="{{ route('tenant.subscription.resume', $tenant) }}">@csrf
                            <button type="submit" class="btn btn-outline-success">{{ __('Keep my subscription') }}</button>
                        </form>
                    @endif
                </div>
            @elseif ($openInvoice)
                <div class="card-footer">
                    <a class="btn btn-primary" href="{{ route('tenant.subscription.invoice', ['tenant' => $tenant, 'invoice' => $openInvoice]) }}">{{ __('Pay invoice :number', ['number' => $openInvoice->invoice_number]) }}</a>
                </div>
            @endif
        </div>

        @if ($usage !== [])
            <div class="card mt-3">
                <div class="card-header"><h2 class="card-title">{{ __('Usage') }}</h2></div>
                <div class="card-body">
                    @foreach ($usage as $code => $row)
                        <div class="mb-3">
                            <div class="d-flex justify-content-between">
                                <span>{{ __($featureNames[$code] ?? $code) }}</span>
                                <span class="{{ $row['over'] ? 'text-danger' : 'text-secondary' }}">{{ $row['usage'] }} / {{ $row['limit'] ?? __('Unlimited') }}</span>
                            </div>
                            @if ($row['limit'])
                                <div class="progress progress-sm"><div class="progress-bar {{ $row['over'] ? 'bg-danger' : '' }}" style="width: {{ min(100, (int) round($row['usage'] * 100 / $row['limit'])) }}%" role="progressbar" aria-valuenow="{{ $row['usage'] }}" aria-valuemin="0" aria-valuemax="{{ $row['limit'] }}"></div></div>
                            @endif
                        </div>
                    @endforeach
                    <p class="text-secondary small mb-0">{{ __('Employees include open invitations. Owners are not counted.') }}</p>
                </div>
            </div>
        @endif

        @if ($paymentInstructions !== '')
            <div class="card mt-3">
                <div class="card-header"><h2 class="card-title">{{ __('How to pay') }}</h2></div>
                <div class="card-body"><p class="mb-0" style="white-space: pre-line">{{ $paymentInstructions }}</p></div>
            </div>
        @endif
    </div>

    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Plans') }}</h2><div class="card-subtitle ms-2 text-secondary">{{ __('Prices in TZS per month. Proposed pricing; tax shown separately on invoices.') }}</div></div>
            <div class="card-body">
                <div class="row row-cards">
                    @foreach ($plans as $plan)
                        @php
                            $price = $plan->priceFor();
                            $isCurrent = $subscription?->plan_id === $plan->id;
                            $map = $plan->featureMap();
                        @endphp
                        <div class="col-md-4">
                            <div class="card card-sm h-100 {{ $isCurrent ? 'border-primary' : '' }}">
                                <div class="card-body d-flex flex-column">
                                    <div class="fw-bold">{{ $plan->name }} @if ($isCurrent)<span class="badge bg-primary-lt ms-1">{{ __('Current') }}</span>@endif</div>
                                    <div class="h3 my-2">{{ $price ? Money::format((string) $price->price, $price->currency) : '—' }}</div>
                                    <ul class="list-unstyled small mb-3 flex-grow-1">
                                        @foreach ($featureNames as $code => $name)
                                            @php $f = $map[$code] ?? null; @endphp
                                            @continue($f === null)
                                            <li class="{{ $f['enabled'] ? '' : 'text-secondary text-decoration-line-through' }}">
                                                <i class="ti {{ $f['enabled'] ? 'ti-check text-success' : 'ti-x' }} me-1" aria-hidden="true"></i>
                                                {{ __($name) }}@if ($f['enabled'] && str_ends_with($code, '.limit')): {{ $f['limit'] ?? __('Unlimited') }}@endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if (! empty($overLimits[$plan->id]) && ! $isCurrent)
                                        <div class="alert alert-warning small p-2">
                                            {{ __('You are over this plan\'s limits for:') }}
                                            {{ collect(array_keys($overLimits[$plan->id]))->map(fn ($c) => __($featureNames[$c] ?? $c))->join(', ') }}.
                                            {{ __('Nothing is deleted, but you cannot add more until you are under the limit.') }}
                                        </div>
                                    @endif
                                    @if ($canManage && $subscription !== null && (! $isCurrent || $subscription->pending_plan_id))
                                        <form method="POST" action="{{ route('tenant.subscription.plan', $tenant) }}">@csrf
                                            <input type="hidden" name="plan" value="{{ $plan->code }}">
                                            <button type="submit" class="btn {{ $isCurrent ? 'btn-outline-secondary' : 'btn-outline-primary' }} w-100">{{ $isCurrent ? __('Keep this plan') : __('Choose :plan', ['plan' => $plan->name]) }}</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($canManage)
                    <p class="text-secondary small mt-3 mb-0">{{ __('Upgrades are invoiced now with a credit for unused paid days and apply when paid. Downgrades apply at the end of the current period. During a trial, the plan changes immediately.') }}</p>
                @endif
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">{{ __('Invoices') }}</h2></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ __('Invoice') }}</th><th>{{ __('Issued') }}</th><th>{{ __('Plan') }}</th><th class="text-end">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            <tr>
                                <td><a href="{{ route('tenant.subscription.invoice', ['tenant' => $tenant, 'invoice' => $invoice]) }}">{{ $invoice->invoice_number }}</a></td>
                                <td>{{ DisplayTime::format($invoice->issued_at, 'd M Y') }}</td>
                                <td>{{ $invoice->plan_name }}</td>
                                <td class="text-end">{{ Money::format((string) $invoice->total, $invoice->currency) }}</td>
                                <td><span class="badge {{ $invoice->status->badgeClass() }}">{{ $invoice->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('No invoices yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($canManage && $subscription !== null && ! $subscription->cancel_at_period_end && $status !== SubscriptionStatus::Restricted)
            <div class="card mt-3 border-danger">
                <div class="card-header"><h2 class="card-title">{{ __('Cancel subscription') }}</h2></div>
                <form method="POST" action="{{ route('tenant.subscription.cancel', $tenant) }}" class="card-body">@csrf
                    <p class="text-secondary">{{ __('Your subscription ends at the end of the current period, with no refund and no grace period. Your data is kept. You can undo this until then.') }}</p>
                    <label class="form-label" for="confirm_slug">{{ __('Type :slug to confirm', ['slug' => $tenant->slug]) }}</label>
                    <input id="confirm_slug" name="confirm_slug" class="form-control @error('confirm_slug') is-invalid @enderror" autocomplete="off" required>
                    @error('confirm_slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-outline-danger mt-2">{{ __('Cancel at period end') }}</button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
