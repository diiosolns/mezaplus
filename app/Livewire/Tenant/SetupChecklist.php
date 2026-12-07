<?php

namespace App\Livewire\Tenant;

use App\Livewire\Concerns\TenantAware;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Services\Restaurant\PublishReadinessService;
use App\Services\Tenancy\TenantSettingsService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Onboarding progress on the restaurant dashboard (SRS §03 workflow). Steps come from
 * PublishReadinessService (real data); steps whose modules arrive in later phases are shown
 * as "coming soon" rather than as working links. Tenant context is re-established on every request (TenantAware).
 */
class SetupChecklist extends Component
{
    use TenantAware;

    public function mount(): void
    {
        $this->authorize('dashboard.view');
    }

    public function dismiss(TenantSettingsService $settings): void
    {
        $this->authorize('settings.manage');

        $settings->set('onboarding.checklist_dismissed', true);
    }

    public function restore(TenantSettingsService $settings): void
    {
        $this->authorize('settings.manage');

        $settings->set('onboarding.checklist_dismissed', false);
    }

    public function render(TenantSettingsService $settings, PublishReadinessService $readiness): View
    {
        $tenant = $this->tenant();
        $draftMenus = Menu::query()->count();
        $check = $readiness->check();
        $canConfigure = $tenant->isActive() && auth()->user()?->can('settings.manage');

        $primary = Branch::query()->where('is_primary', true)->first();
        $steps = [
            ['label' => __('Restaurant registered'), 'done' => true, 'detail' => $tenant->name, 'url' => null],
            ['label' => __('Primary branch created'), 'done' => $primary !== null, 'detail' => $primary?->name, 'url' => null],
        ];
        foreach ($check->items as $item) {
            $steps[] = [
                'label' => $item->label,
                'done' => $item->done,
                'detail' => $item->done ? null : ($item->hint ?? ($item->blocking ? __('Required to publish') : __('Recommended'))),
                'url' => $item->done || ! $canConfigure ? null : $item->url,
            ];
        }
        $steps[] = ['label' => __('Draft menu created'), 'done' => $draftMenus > 0, 'detail' => __('Menus: :count', ['count' => $draftMenus]), 'url' => null];
        $steps[] = ['label' => __('Add menu items'), 'done' => false, 'detail' => __('Coming soon'), 'url' => null];
        $steps[] = ['label' => __('Generate QR codes'), 'done' => false, 'detail' => __('Coming soon'), 'url' => null];
        $steps[] = ['label' => __('Publish your menu'), 'done' => false, 'detail' => __('Coming soon'), 'url' => null];

        return view('livewire.tenant.setup-checklist', [
            'dismissed' => (bool) $settings->get('onboarding.checklist_dismissed', false),
            'steps' => $steps,
            'percent' => $check->percent(),
            'ready' => $check->ready(),
            'setupUrl' => $canConfigure ? route('tenant.setup', $tenant) : null,
        ]);
    }
}
