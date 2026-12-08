<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationTemplateService;
use App\Support\Notification\NotificationEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Platform e-mail templates per event and language (ADR-0021 §19). Needs platform.settings.manage. */
class NotificationTemplateController extends Controller
{
    public function __construct(private readonly NotificationTemplateService $templates, private readonly AuditService $audit) {}

    public function index(): View
    {
        Gate::authorize('platform.settings.manage');
        $rows = [];
        foreach (NotificationEvents::all() as $event => $def) {
            foreach (NotificationTemplateService::LOCALES as $locale) {
                $saved = $this->templates->find($event, $locale);
                $rows[] = ['event' => $event, 'def' => $def, 'locale' => $locale, 'saved' => $saved,
                    'subject' => $saved['subject'] ?? __($def['subject'], [], $locale), 'content' => $saved['content'] ?? __($def['content'], [], $locale)];
            }
        }

        return view('platform.settings.notifications', ['rows' => $rows]);
    }

    public function update(Request $request, string $event, string $locale): RedirectResponse
    {
        Gate::authorize('platform.settings.manage');
        abort_unless(NotificationEvents::exists($event) && in_array($locale, NotificationTemplateService::LOCALES, true), 404);
        if ($request->boolean('reset')) {
            $this->templates->reset($event, $locale);
            $this->audit->record('platform.notification_template_reset', null, ['event' => $event, 'locale' => $locale], tenantId: null);

            return back()->with('status', __('Back to the built-in text.'));
        }
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:5000'],
        ]);
        $this->templates->save($event, $locale, trim($data['subject']), trim(str_replace("\r\n", "\n", $data['content'])), $request->user());
        $this->audit->record('platform.notification_template_saved', null, ['event' => $event, 'locale' => $locale], tenantId: null);

        return back()->with('status', __('Template saved.'));
    }
}
