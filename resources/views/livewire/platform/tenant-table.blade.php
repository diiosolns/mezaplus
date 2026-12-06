<div class="card">
    <div class="card-body border-bottom py-3">
        <div class="row g-2">
            <div class="col-md-6">
                <label class="visually-hidden" for="tenant-search">{{ __('Search') }}</label>
                <input id="tenant-search" type="search" class="form-control" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by name, address or owner email') }}" maxlength="100">
            </div>
            <div class="col-md-3">
                <label class="visually-hidden" for="tenant-status">{{ __('Status') }}</label>
                <select id="tenant-status" class="form-select" wire:model.live="status">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Restaurant') }}</th>
                    <th>{{ __('Owner') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="text-end">{{ __('Branches') }}</th>
                    <th>{{ __('Registered') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    <tr wire:key="tenant-{{ $tenant->public_id }}">
                        <td>
                            <a href="{{ route('platform.tenants.show', ['tenant' => $tenant->public_id]) }}">{{ $tenant->name }}</a>
                            <div class="text-secondary small"><code>{{ $tenant->slug }}</code></div>
                        </td>
                        <td>
                            @foreach ($tenant->owners as $owner)
                                <div>{{ $owner->user->name }}</div>
                                <div class="text-secondary small">{{ $owner->user->email }}</div>
                            @endforeach
                        </td>
                        <td><span class="badge {{ $tenant->status->badgeClass() }}">{{ $tenant->status->label() }}</span></td>
                        <td class="text-end">{{ $tenant->branches_count }}</td>
                        <td class="text-secondary">{{ \App\Support\DisplayTime::format($tenant->created_at) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="empty py-4">
                                <p class="empty-title">{{ __('No restaurants found.') }}</p>
                                <p class="empty-subtitle text-secondary">{{ __('Try a different search or status.') }}</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($tenants->hasPages())
        <div class="card-footer">{{ $tenants->links() }}</div>
    @endif
</div>
