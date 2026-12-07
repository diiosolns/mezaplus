<?php

namespace App\Livewire\Tenant;

use App\Exceptions\Access\InvitationResendLimited;
use App\Exceptions\Access\InvitationUnavailable;
use App\Livewire\Concerns\TenantAware;
use App\Models\Tenancy\EmployeeInvitation;
use App\Models\Tenancy\TenantMembership;
use App\Services\Access\EmployeeService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Open and recent invitations with re-send and revoke. Tokens are never shown: re-sending
 * issues a new one and emails it. Actions re-check permission and authority server-side.
 */
class InvitationTable extends Component
{
    use TenantAware;

    public bool $showClosed = false;

    public function mount(): void
    {
        $this->authorize('viewAny', EmployeeInvitation::class);
    }

    public function resend(string $invitation, EmployeeService $employees): void
    {
        $target = $this->find($invitation);
        $this->authorize('manage', $target);

        try {
            $employees->resend($target, auth()->user());
            session()->now('status', __('Invitation re-sent to :email.', ['email' => $target->email]));
        } catch (InvitationResendLimited|InvitationUnavailable $e) {
            session()->now('error', $e->getMessage());
        }
    }

    public function revoke(string $invitation, EmployeeService $employees): void
    {
        $target = $this->find($invitation);
        $this->authorize('manage', $target);

        try {
            $employees->revoke($target, auth()->user());
            session()->now('status', __('Invitation revoked.'));
        } catch (InvitationUnavailable $e) {
            session()->now('error', $e->getMessage());
        }
    }

    public function render(): View
    {
        $this->authorize('viewAny', EmployeeInvitation::class);

        $invitations = EmployeeInvitation::query()
            ->with('inviter:id,name')
            ->when(! $this->showClosed, fn ($q) => $q->whereNull('accepted_at')->whereNull('revoked_at'))
            ->latest('created_at')->latest('id')
            ->limit(50)
            ->get();

        return view('livewire.tenant.invitation-table', [
            'invitations' => $invitations,
            'canManage' => auth()->user()->can('create', TenantMembership::class),
        ]);
    }

    private function find(string $publicId): EmployeeInvitation
    {
        return EmployeeInvitation::query()->where('public_id', $publicId)->firstOrFail();
    }
}
