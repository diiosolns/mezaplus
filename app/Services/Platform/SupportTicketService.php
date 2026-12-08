<?php

namespace App\Services\Platform;

use App\Enums\Platform\TicketPriority;
use App\Enums\Platform\TicketStatus;
use App\Exceptions\Platform\PlatformOperationRejected;
use App\Jobs\Notification\SendOperationalNotificationJob;
use App\Models\Platform\SupportTicket;
use App\Models\Platform\SupportTicketMessage;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Support\Notification\NotificationEvents;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Support tickets (ADR-0021 §16). Text only, no attachments, no impersonation.
 *
 * - Restaurant side: owners and members with settings.manage open tickets and reply; every
 *   active member can read them.
 * - Platform side: platform.support.view reads, platform.support.manage replies, assigns and
 *   changes status. Every time platform staff open a ticket it is audited as support access
 *   in the restaurant's own audit log.
 * - E-mails (new ticket → support staff; reply → the other side) are queued after commit.
 */
class SupportTicketService
{
    public const MAX_MESSAGE = 5000;

    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly PlatformAccessService $platform,
        private readonly AuditService $audit,
    ) {}

    public function canOpen(User $user, Tenant $tenant): bool
    {
        $membership = $this->access->activeMembership($user, $tenant);

        return $membership !== null && ($membership->is_owner || $this->access->can($user, 'settings.manage', $tenant));
    }

    public function open(Tenant $tenant, User $user, mixed $subject, mixed $message, mixed $priority): SupportTicket
    {
        if (! $this->canOpen($user, $tenant)) {
            throw new PlatformOperationRejected('forbidden', __('Only owners and members who manage settings can open support tickets.'));
        }
        $subject = self::text($subject, 150, 'subject', __('Enter a subject.'));
        $message = self::text($message, self::MAX_MESSAGE, 'message', __('Describe how we can help.'));
        $priority = TicketPriority::tryFrom((string) $priority) ?? TicketPriority::Normal;
        if (SupportTicket::acrossTenants()->where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subHour())->count() >= 10) {
            throw new PlatformOperationRejected('limit', __('Too many tickets in the last hour. Add to an open ticket instead.'));
        }

        return $this->context->run($tenant, fn (): SupportTicket => DB::transaction(function () use ($tenant, $user, $subject, $message, $priority): SupportTicket {
            $ticket = new SupportTicket;
            $ticket->forceFill(['created_by' => $user->id, 'subject' => $subject, 'priority' => $priority,
                'status' => TicketStatus::Open, 'last_message_at' => now()])->save();
            $this->addMessage($ticket, $user, 'restaurant', $message);
            $this->audit->record('support.ticket_opened', $ticket, ['subject' => $subject, 'priority' => $priority->value], actor: $user);
            foreach ($this->platform->userIdsWith('platform.support.manage') as $id) {
                SendOperationalNotificationJob::dispatch(NotificationEvents::SUPPORT_TICKET_CREATED, null, 'user', $id,
                    ['restaurant' => $tenant->name, 'subject' => $subject, 'priority' => $priority->label()],
                    route('platform.support.show', ['ticket' => $ticket->public_id]), 'Open ticket');
            }

            return $ticket;
        }));
    }

    public function replyAsRestaurant(Tenant $tenant, SupportTicket $ticket, User $user, mixed $message): void
    {
        if ($ticket->tenant_id !== $tenant->id || ! $this->canOpen($user, $tenant)) {
            throw new PlatformOperationRejected('forbidden', __('You are not allowed to do this.'));
        }
        $message = self::text($message, self::MAX_MESSAGE, 'message', __('Write a reply.'));
        $this->context->run($tenant, function () use ($tenant, $ticket, $user, $message): void {
            DB::transaction(function () use ($tenant, $ticket, $user, $message): void {
                $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === TicketStatus::Closed) {
                    throw new PlatformOperationRejected('closed', __('This ticket is closed. Open a new ticket.'));
                }
                $this->addMessage($locked, $user, 'restaurant', $message);
                // A reply reopens a resolved ticket or one waiting on the restaurant.
                $status = in_array($locked->status, [TicketStatus::Resolved, TicketStatus::WaitingOnRestaurant], true) ? TicketStatus::Open : $locked->status;
                $locked->forceFill(['status' => $status, 'last_message_at' => now()])->save();
                $this->audit->record('support.restaurant_replied', $locked, [], actor: $user);
                $recipients = $locked->assigned_to !== null ? [(int) $locked->assigned_to] : $this->platform->userIdsWith('platform.support.manage');
                foreach ($recipients as $id) {
                    SendOperationalNotificationJob::dispatch(NotificationEvents::SUPPORT_REPLY, null, 'user', $id,
                        ['restaurant' => $tenant->name, 'subject' => $locked->subject],
                        route('platform.support.show', ['ticket' => $locked->public_id]), 'Open ticket');
                }
            });
        });
    }

    /** Platform staff open a ticket: audited as support access in the restaurant's log. */
    public function recordAccess(SupportTicket $ticket, User $actor): void
    {
        $this->audit->record('support.ticket_viewed', $ticket, ['by' => 'platform'], tenantId: $ticket->tenant_id, actor: $actor);
    }

    /** @param array{message?: mixed, status?: mixed, priority?: mixed, assign?: mixed} $data */
    public function respondAsPlatform(SupportTicket $ticket, User $actor, array $data): void
    {
        if (! $this->platform->can($actor, 'platform.support.manage')) {
            throw new PlatformOperationRejected('forbidden', __('You are not allowed to do this.'));
        }
        $message = is_string($data['message'] ?? null) && trim($data['message']) !== '' ? self::text($data['message'], self::MAX_MESSAGE, 'message', '') : null;
        $status = isset($data['status']) && $data['status'] !== '' ? (TicketStatus::tryFrom((string) $data['status']) ?? throw new PlatformOperationRejected('status', __('Choose a status.'))) : null;
        $priority = isset($data['priority']) && $data['priority'] !== '' ? TicketPriority::tryFrom((string) $data['priority']) : null;
        $assign = null;
        if (array_key_exists('assign', $data) && $data['assign'] !== null && $data['assign'] !== '') {
            $assignee = User::query()->where('public_id', (string) $data['assign'])->first();
            if ($assignee === null || ! $this->platform->can($assignee, 'platform.support.manage')) {
                throw new PlatformOperationRejected('assign', __('Choose a member of platform support.'));
            }
            $assign = $assignee->id;
        }
        if ($message === null && $status === null && $priority === null && $assign === null) {
            throw new PlatformOperationRejected('message', __('Write a reply or change the ticket.'));
        }
        $tenant = Tenant::query()->findOrFail($ticket->tenant_id);

        $this->context->run($tenant, function () use ($tenant, $ticket, $actor, $message, $status, $priority, $assign): void {
            DB::transaction(function () use ($tenant, $ticket, $actor, $message, $status, $priority, $assign): void {
                $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
                $changes = [];
                if ($message !== null) {
                    $this->addMessage($locked, $actor, 'platform', $message);
                    $locked->last_message_at = now();
                    $status ??= $locked->status === TicketStatus::Open ? TicketStatus::InProgress : $locked->status;
                    if ($locked->status === TicketStatus::Closed && $status === TicketStatus::Closed) {
                        $status = TicketStatus::InProgress;
                    }
                }
                if ($status !== null && $status !== $locked->status) {
                    $changes['status'] = [$locked->status->value, $status->value];
                    $locked->status = $status;
                    $locked->closed_at = $status === TicketStatus::Closed ? now() : null;
                }
                if ($priority !== null && $priority !== $locked->priority) {
                    $changes['priority'] = [$locked->priority->value, $priority->value];
                    $locked->priority = $priority;
                }
                if ($assign !== null && $assign !== $locked->assigned_to) {
                    $changes['assigned_to'] = $assign;
                    $locked->assigned_to = $assign;
                }
                $locked->save();
                $this->audit->record('support.platform_updated', $locked, ['replied' => $message !== null] + $changes, tenantId: $tenant->id, actor: $actor);
                if ($message !== null && $locked->created_by !== null) {
                    SendOperationalNotificationJob::dispatch(NotificationEvents::SUPPORT_REPLY, $tenant->id, 'user', (int) $locked->created_by,
                        ['restaurant' => $tenant->name, 'subject' => $locked->subject],
                        route('tenant.support.show', ['tenant' => $tenant->slug, 'ticket' => $locked->public_id]), 'Open ticket');
                }
            });
        });
    }

    private function addMessage(SupportTicket $ticket, User $user, string $side, string $message): void
    {
        (new SupportTicketMessage)->forceFill(['ticket_id' => $ticket->id, 'user_id' => $user->id, 'author_side' => $side, 'message' => $message])->save();
    }

    private static function text(mixed $value, int $max, string $field, string $empty): string
    {
        $value = is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : '';
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        if ($value === '') {
            throw new PlatformOperationRejected($field, $empty);
        }
        if (mb_strlen($value) > $max) {
            throw new PlatformOperationRejected($field, __('Keep it under :max characters.', ['max' => $max]));
        }

        return $value;
    }
}
