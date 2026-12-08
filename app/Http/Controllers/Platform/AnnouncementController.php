<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Platform\AnnouncementAudience;
use App\Exceptions\Platform\PlatformOperationRejected;
use App\Http\Controllers\Controller;
use App\Models\Platform\PlatformAnnouncement;
use App\Services\Platform\AnnouncementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Platform announcements (ADR-0021 §15). Needs platform.announcements.manage. */
class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $announcements) {}

    public function index(): View
    {
        Gate::authorize('platform.announcements.manage');

        return view('platform.announcements.index', [
            'announcements' => PlatformAnnouncement::query()->with('author')->latest('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('platform.announcements.manage');

        return $this->form(null);
    }

    public function edit(PlatformAnnouncement $announcement): View
    {
        Gate::authorize('platform.announcements.manage');

        return $this->form($announcement);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('platform.announcements.manage');

        return $this->save(null, $request);
    }

    public function update(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('platform.announcements.manage');

        return $this->save($announcement, $request);
    }

    public function publish(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('platform.announcements.manage');
        try {
            $this->announcements->publish($announcement, $request->user());
        } catch (PlatformOperationRejected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Announcement published.'));
    }

    public function archive(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('platform.announcements.manage');
        $this->announcements->archive($announcement, $request->user());

        return back()->with('status', __('Announcement archived.'));
    }

    private function save(?PlatformAnnouncement $announcement, Request $request): RedirectResponse
    {
        try {
            $saved = $this->announcements->save($announcement, $request->only(['title', 'content', 'audience', 'plans', 'starts_at', 'ends_at']), $request->user());
        } catch (PlatformOperationRejected $e) {
            return back()->withErrors([$e->reason => $e->getMessage()])->withInput();
        }

        return redirect()->route('platform.announcements.edit', $saved)->with('status', __('Announcement saved.'));
    }

    private function form(?PlatformAnnouncement $announcement): View
    {
        return view('platform.announcements.form', [
            'announcement' => $announcement,
            'audiences' => AnnouncementAudience::cases(),
            'plans' => DB::table('subscription_plans')->orderBy('sort_order')->get(['code', 'name']),
            'timezone' => (string) config('mezaplus.display_timezone'),
        ]);
    }
}
