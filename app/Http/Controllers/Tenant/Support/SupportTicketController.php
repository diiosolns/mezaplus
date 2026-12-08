<?php

namespace App\Http\Controllers\Tenant\Support;

use App\Enums\Platform\TicketPriority;
use App\Exceptions\Platform\PlatformOperationRejected;
use App\Http\Controllers\Controller;
use App\Models\Platform\PlatformAnnouncement;
use App\Models\Platform\SupportTicket;
use App\Models\Tenancy\Tenant;
use App\Services\Platform\AnnouncementService;
use App\Services\Platform\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Support tickets in the workspace (ADR-0021 §16): every member can read this restaurant's
 * tickets; owners and members with settings.manage open them and reply. Text only.
 */
class SupportTicketController extends Controller
{
    public function __construct(private readonly SupportTicketService $tickets) {}

    public function index(Request $request, Tenant $tenant): View
    {
        return view('tenant.support.index', [
            'tenant' => $tenant,
            'tickets' => SupportTicket::query()->latest('last_message_at')->paginate(20),
            'canOpen' => $this->tickets->canOpen($request->user(), $tenant),
            'priorities' => TicketPriority::cases(),
        ]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        try {
            $ticket = $this->tickets->open($tenant, $request->user(), $request->input('subject'), $request->input('message'), $request->input('priority'));
        } catch (PlatformOperationRejected $e) {
            if ($e->reason === 'forbidden') {
                abort(403);
            }

            return back()->withErrors([$e->reason => $e->getMessage()])->withInput();
        }

        return redirect()->route('tenant.support.show', [$tenant, $ticket])->with('status', __('Ticket sent. Our team will reply here.'));
    }

    public function show(Request $request, Tenant $tenant, SupportTicket $ticket): View
    {
        return view('tenant.support.show', [
            'tenant' => $tenant,
            'ticket' => $ticket->load(['messages.user', 'author']),
            'canReply' => $this->tickets->canOpen($request->user(), $tenant),
        ]);
    }

    public function reply(Request $request, Tenant $tenant, SupportTicket $ticket): RedirectResponse
    {
        try {
            $this->tickets->replyAsRestaurant($tenant, $ticket, $request->user(), $request->input('message'));
        } catch (PlatformOperationRejected $e) {
            if ($e->reason === 'forbidden') {
                abort(403);
            }

            return back()->withErrors(['message' => $e->getMessage()])->withInput();
        }

        return back()->with('status', __('Reply sent.'));
    }

    /** Dismiss a platform announcement banner (any member, for themselves). */
    public function dismiss(Request $request, Tenant $tenant, PlatformAnnouncement $announcement, AnnouncementService $announcements): RedirectResponse
    {
        $announcements->dismiss($announcement, $request->user());

        return back();
    }
}
