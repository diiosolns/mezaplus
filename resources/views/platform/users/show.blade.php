@extends('layouts.platform')
@section('title', $user->name)
@section('content')
<div class="row row-cards">
    <div class="col-lg-5">
        <div class="card">
            <div class="card-body">
                <dl class="mb-0">
                    <dt>{{ __('Email') }}</dt><dd>{{ $user->email }} @if ($user->hasVerifiedEmail())<span class="badge bg-green-lt ms-1">{{ __('Verified') }}</span>@else<span class="badge bg-yellow-lt ms-1">{{ __('Not verified') }}</span>@endif</dd>
                    <dt>{{ __('Phone') }}</dt><dd>{{ $user->phone ?? '—' }}</dd>
                    <dt>{{ __('Status') }}</dt><dd><span class="badge {{ $user->status === \App\Enums\UserStatus::Active ? 'bg-green-lt' : 'bg-red-lt' }}">{{ __(ucfirst($user->status->value)) }}</span></dd>
                    <dt>{{ __('Last sign-in') }}</dt><dd>{{ $user->last_login_at ? \App\Support\DisplayTime::format($user->last_login_at) : '—' }}</dd>
                    <dt>{{ __('Registered') }}</dt><dd>{{ \App\Support\DisplayTime::format($user->created_at) }}</dd>
                </dl>
            </div>
            @if ($canChangeStatus)
                <div class="card-footer">
                    <form method="POST" action="{{ route('platform.users.status', $user) }}" novalidate>
                        @csrf @method('PATCH')
                        @if ($user->status === \App\Enums\UserStatus::Active)
                            <input type="hidden" name="status" value="suspended">
                            <label class="form-label required" for="reason">{{ __('Reason') }}</label>
                            <input id="reason" name="reason" class="form-control mb-2 @error('reason') is-invalid @enderror" maxlength="255" required>
                            @error('reason')<div class="invalid-feedback mb-2">{{ $message }}</div>@enderror
                            <button type="submit" class="btn btn-outline-danger w-100">{{ __('Suspend account') }}</button>
                        @else
                            <input type="hidden" name="status" value="active">
                            <button type="submit" class="btn btn-outline-success w-100">{{ __('Reactivate account') }}</button>
                        @endif
                    </form>
                </div>
            @endif
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">{{ __('Two-step sign-in') }}</h2></div>
            <div class="card-body">
                @if ($twoFactorEnabled)
                    <span class="badge bg-green-lt">{{ __('On') }}</span>
                @else
                    <span class="badge bg-secondary-lt">{{ __('Off') }}</span>
                @endif
            </div>
            @if ($twoFactorEnabled && $canResetTwoFactor)
                <div class="card-footer">
                    <form method="POST" action="{{ route('platform.users.two-factor.reset', $user) }}" novalidate>
                        @csrf @method('DELETE')
                        <p class="text-secondary small">{{ __('Only for someone who lost their phone and recovery codes, after checking who they are by phone or in person. They will set it up again at their next sign-in.') }}</p>
                        <label class="form-label required" for="two_factor_reason">{{ __('Reason') }}</label>
                        <input id="two_factor_reason" name="two_factor_reason" class="form-control mb-2 @error('two_factor_reason') is-invalid @enderror" maxlength="255" required>
                        @error('two_factor_reason')<div class="invalid-feedback mb-2">{{ $message }}</div>@enderror
                        <button type="submit" class="btn btn-outline-danger w-100">{{ __('Reset two-step sign-in') }}</button>
                    </form>
                </div>
            @endif
        </div>

        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">{{ __('Platform roles') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($platformRoles as $role)
                    <div class="list-group-item d-flex align-items-center">
                        <span class="flex-fill">{{ __($role->name) }}</span>
                        @if ($canManageRoles)
                            <form method="POST" action="{{ route('platform.users.roles.revoke', ['user' => $user, 'roleCode' => $role->code]) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Revoke') }}</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No platform role. This account cannot open the platform area.') }}</div>
                @endforelse
            </div>
            @if ($canManageRoles)
                <div class="card-footer">
                    <form method="POST" action="{{ route('platform.users.roles.grant', $user) }}" class="d-flex gap-2">
                        @csrf
                        <label class="visually-hidden" for="role">{{ __('Role') }}</label>
                        <select id="role" name="role" class="form-select">
                            @foreach ($allPlatformRoles as $role)
                                <option value="{{ $role->code }}">{{ __($role->name) }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary">{{ __('Grant') }}</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><h2 class="card-title">{{ __('Restaurant memberships') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($memberships as $membership)
                    <div class="list-group-item d-flex align-items-center">
                        <div class="flex-fill">
                            <a href="{{ route('platform.tenants.show', ['tenant' => $membership->tenant->public_id]) }}">{{ $membership->tenant->name }}</a>
                            <div class="text-secondary small">{{ $membership->is_owner ? __('Owner') : __('Team member') }}</div>
                        </div>
                        <span class="badge {{ $membership->status->badgeClass() }}">{{ $membership->status->label() }}</span>
                    </div>
                @empty
                    <div class="list-group-item text-secondary">{{ __('Not a member of any restaurant.') }}</div>
                @endforelse
            </div>
            <div class="card-footer text-secondary small">{{ __('Restaurant access is managed by each restaurant. Platform staff do not change it.') }}</div>
        </div>
        <div class="card mt-3">
            <div class="card-header"><h2 class="card-title">{{ __('Recent account activity') }}</h2></div>
            <div class="list-group list-group-flush">
                @forelse ($activity as $entry)
                    <div class="list-group-item"><code>{{ $entry->action }}</code><span class="text-secondary small ms-2">{{ \App\Support\DisplayTime::format($entry->occurred_at) }}</span></div>
                @empty
                    <div class="list-group-item text-secondary">{{ __('No activity recorded.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
