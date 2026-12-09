<div class="card">
    <div class="card-body border-bottom py-3">
        <div class="row g-2">
            <div class="col-md-8">
                <label class="visually-hidden" for="c-search">{{ __('Search') }}</label>
                <input id="c-search" type="search" wire:model.live.debounce.400ms="search" class="form-control" placeholder="{{ __('Exact phone or email, or the start of the name') }}" maxlength="254" autocomplete="off">
            </div>
            <div class="col-md-4">
                <label class="visually-hidden" for="c-status">{{ __('Status') }}</label>
                <select id="c-status" wire:model.live="status" class="form-select">
                    <option value="">{{ __('Active and blocked') }}</option>
                    @foreach ($statuses as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                </select>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr><th>{{ __('Customer') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Member since') }}</th><th class="text-end">{{ __('Visits') }}</th><th>{{ __('Personal offers') }}</th><th>{{ __('Status') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr wire:key="c-{{ $customer->public_id }}">
                        <td><a href="{{ route('tenant.customers.show', [app(\App\Support\TenantContext::class)->tenant(), $customer]) }}">{{ filled($customer->name) ? $customer->name : __('No name') }}</a></td>
                        <td class="small text-secondary">
                            @if ($fullContact)
                                {{ collect([$customer->phone(), $customer->email()])->filter()->implode(' · ') ?: '—' }}
                            @else
                                {{ collect([$customer->maskedPhone(), $customer->maskedEmail()])->filter()->implode(' · ') ?: '—' }}
                            @endif
                        </td>
                        <td class="small">{{ $customer->registered_at->setTimezone(app(\App\Support\TenantContext::class)->tenant()->timezone)->format('j M Y') }}</td>
                        <td class="text-end">{{ $customer->visit_count }}</td>
                        <td>@if ($customer->marketing)<span class="badge bg-green-lt">{{ __('On') }}</span>@else<span class="badge bg-secondary-lt">{{ __('Off') }}</span>@endif</td>
                        <td><span class="badge {{ $customer->status->badgeClass() }}">{{ $customer->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">{{ $search !== '' ? __('No customer matches. Phone numbers and emails must be typed in full.') : __('No customers yet. Customers appear here after they confirm their phone or email on your restaurant page.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($customers->hasPages())<div class="card-footer">{{ $customers->links() }}</div>@endif
</div>
