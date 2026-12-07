<div class="card">
    <div class="card-header">
        <h2 class="card-title">{{ __('Invitations') }}</h2>
        <div class="card-actions">
            <label class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" wire:model.live="showClosed">
                <span class="form-check-label">{{ __('Show accepted and revoked') }}</span>
            </label>
        </div>
    </div>
    <div class="card-body py-2">@include('partials.flash')</div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>{{ __('Email') }}</th>
                    <th>{{ __('Invited by') }}</th>
                    <th>{{ __('Expires') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="w-1"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invitations as $invitation)
                    @php($state = $invitation->status())
                    <tr wire:key="invitation-{{ $invitation->public_id }}">
                        <td>{{ $invitation->email }}@if ($invitation->name)<div class="text-secondary small">{{ $invitation->name }}</div>@endif</td>
                        <td class="text-secondary">{{ $invitation->inviter?->name ?? '—' }}</td>
                        <td class="text-secondary">{{ \App\Support\DisplayTime::format($invitation->expires_at) }}</td>
                        <td><span class="badge {{ $state->badgeClass() }}">{{ $state->label() }}</span></td>
                        <td class="text-nowrap">
                            @if ($canManage && $invitation->isOpen())
                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="resend('{{ $invitation->public_id }}')">{{ __('Re-send') }}</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" wire:click="revoke('{{ $invitation->public_id }}')" wire:confirm="{{ __('Revoke the invitation for :email?', ['email' => $invitation->email]) }}">{{ __('Revoke') }}</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-secondary text-center py-4">{{ __('No open invitations.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
