<div class="card">
    <div class="card-body border-bottom py-3">
        <div class="row g-2 align-items-center">
            <div class="col-md-5">
                <label class="visually-hidden" for="user-search">{{ __('Search') }}</label>
                <input id="user-search" type="search" class="form-control" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by name, email or phone') }}" maxlength="100">
            </div>
            <div class="col-md-3">
                <label class="visually-hidden" for="user-status">{{ __('Status') }}</label>
                <select id="user-status" class="form-select" wire:model.live="status">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ __(ucfirst($option->value)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" wire:model.live="staffOnly">
                    <span class="form-check-label">{{ __('Platform staff only') }}</span>
                </label>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Name') }}</th>
                    <th>{{ __('Platform roles') }}</th>
                    <th class="text-end">{{ __('Restaurants') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Registered') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $user)
                    <tr wire:key="user-{{ $user->public_id }}">
                        <td><a href="{{ route('platform.users.show', $user) }}">{{ $user->name }}</a>
                            <div class="text-secondary small">{{ $user->email }}</div></td>
                        <td>@foreach ($user->platformRoles as $role)<span class="badge bg-purple-lt me-1">{{ __($role->name) }}</span>@endforeach</td>
                        <td class="text-end">{{ $user->memberships_count }}</td>
                        <td><span class="badge {{ $user->status === \App\Enums\UserStatus::Active ? 'bg-green-lt' : 'bg-red-lt' }}">{{ __(ucfirst($user->status->value)) }}</span></td>
                        <td class="text-secondary">{{ \App\Support\DisplayTime::format($user->created_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('No users found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($users->hasPages())
        <div class="card-footer">{{ $users->links() }}</div>
    @endif
</div>
