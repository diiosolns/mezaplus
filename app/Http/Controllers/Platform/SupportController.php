<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Platform\TicketPriority;
use App\Enums\Platform\TicketStatus;
use App\Exceptions\Platform\PlatformOperationRejected;
use App\Http\Controllers\Controller;
use App\Models\Platform\SupportTicket;
use App\Models\Platform\SupportTicketMessage;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Services\Platform\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Platform support queue (ADR-0021 §16). Reading needs platform.support.view and every
 * opened ticket is audited as support access in the restaurant's audit log; replying,
 * assigning and changing status need platform.support.manage.
 */
class SupportController extends Controller
{
    public function __construct(private readonly SupportTicketService $tickets) {}

    public function index(Request $request): View
    {
        Gate::authorize('platform.support.view');
        $status = TicketStatus::tryFrom((string) $request->query('status'));
        $tickets = SupportTicket::acrossTenants()->with(['assignee'])
            ->when($status !== null, fn ($q) => $q->where('status', $status->value), fn ($q) => $q->whereNotIn('status', [TicketStatus::Closed->value, TicketStatus::Resolved->value]))
            ->when($request->query('mine') === '1', fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->orderByRaw("FIELD(priority, 'urgent', 'high', 'normal', 'low')")->orderByDesc('last_message_at')->paginate(25)->withQueryString();

        return view('platform.support.index', [
            'tickets' => $tickets,
            'tenantNames' => Tenant::query()->whereIn('id', $tickets->pluck('tenant_id')->unique())->pluck('name', 'id'),
            'statuses' => TicketStatus::cases(),
        ]);
    }

    public function show(Request $request, string $ticket, PlatformAccessService $platform): View
    {
        Gate::authorize('platform.support.view');
        $model = SupportTicket::acrossTenants()->where('public_id', $ticket)->with(['author', 'assignee'])->firstOrFail();
        $this->tickets->recordAccess($model, $request->user());

        return view('platform.support.show', [
            'ticket' => $model,
            'tenant' => Tenant::query()->findOrFail($model->tenant_id),
            'messages' => SupportTicketMessage::acrossTenants()->where('tenant_id', $model->tenant_id)->where('ticket_id', $model->id)->with('user')->orderBy('id')->get(),
            'canManage' => Gate::allows('platform.support.manage'),
            'statuses' => TicketStatus::cases(),
            'priorities' => TicketPriority::cases(),
            'agents' => User::query()->whereIn('id', $platform->userIdsWith('platform.support.manage'))->orderBy('name')->get(['public_id', 'name', 'id']),
        ]);
    }

    public function update(Request $request, string $ticket): RedirectResponse
    {
        Gate::authorize('platform.support.manage');
        $model = SupportTicket::acrossTenants()->where('public_id', $ticket)->firstOrFail();
        try {
            $this->tickets->respondAsPlatform($model, $request->user(), $request->only(['message', 'status', 'priority', 'assign']));
        } catch (PlatformOperationRejected $e) {
            return back()->withErrors([$e->reason => $e->getMessage()])->withInput();
        }

        return back()->with('status', __('Ticket updated.'));
    }
}
