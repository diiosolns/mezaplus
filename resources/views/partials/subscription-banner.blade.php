@php
    use App\Enums\Billing\SubscriptionStatus;
    use App\Services\Billing\SubscriptionService;
    use App\Support\DisplayTime;

    $billing = app(SubscriptionService::class);
    $sub = $billing->current($currentTenant);
    $subStatus = $billing->effectiveStatus($sub);
    $canSeeBilling = Gate::allows('subscription.view');
    $link = $canSeeBilling ? route('tenant.subscription.show', $currentTenant) : null;
    $banner = null;

    if ($subStatus === SubscriptionStatus::Restricted) {
        $banner = ['danger', $canSeeBilling
            ? __('Your subscription has ended. Most of the workspace is restricted until it is renewed. Your data is kept safe.')
            : __('This restaurant\'s subscription has ended. Ask the owner to renew it.')];
    } elseif ($canSeeBilling && $subStatus === SubscriptionStatus::Grace) {
        $banner = ['warning', __('Payment is overdue. Access will be restricted on :date unless the invoice is paid.', ['date' => DisplayTime::format($sub->grace_ends_at, 'd M Y')])];
    } elseif ($canSeeBilling && $sub?->cancel_at_period_end) {
        $banner = ['warning', __('Your subscription is cancelled and ends on :date.', ['date' => DisplayTime::format($sub->ends_at, 'd M Y')])];
    } elseif ($canSeeBilling && $subStatus === SubscriptionStatus::Trialing && $sub->ends_at->lte(now()->addDays(7))) {
        $banner = ['info', __('Your free trial ends on :date. Choose a plan to continue without interruption.', ['date' => DisplayTime::format($sub->ends_at, 'd M Y')])];
    }
@endphp
{{-- Not on the subscription pages themselves: they show the status in full. --}}
@if ($banner && ! request()->routeIs('tenant.subscription.*'))
    <div class="alert alert-{{ $banner[0] }} d-flex justify-content-between align-items-center flex-wrap gap-2" role="status">
        <span>{{ $banner[1] }}</span>
        @if ($link)<a href="{{ $link }}" class="btn btn-sm btn-{{ $banner[0] }}">{{ __('View subscription') }}</a>@endif
    </div>
@endif
