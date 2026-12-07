<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link @if (request()->routeIs('platform.subscriptions.*')) active @endif" href="{{ route('platform.subscriptions.index') }}">{{ __('Subscriptions') }}</a></li>
    <li class="nav-item"><a class="nav-link @if (request()->routeIs('platform.invoices.*')) active @endif" href="{{ route('platform.invoices.index') }}">{{ __('Invoices') }}</a></li>
    <li class="nav-item"><a class="nav-link @if (request()->routeIs('platform.payments.*')) active @endif" href="{{ route('platform.payments.index') }}">{{ __('Payments') }}</a></li>
</ul>
@error('billing')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
