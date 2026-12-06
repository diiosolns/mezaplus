<?php

namespace App\Livewire\Tenant;

use App\Livewire\Concerns\TenantAware;
use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Services\Tenancy\TenantSettingsService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Onboarding progress on the restaurant dashboard (SRS §03 workflow). Steps reflect real
 * data; steps whose modules arrive in later phases are shown as "coming soon" rather than
 * as working links. Tenant context is re-established on every request (TenantAware).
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

    public function render(TenantSettingsService $settings): View
    {
        $primaryBranch = Branch::query()->where('is_primary', true)->first();
        $draftMenus = Menu::query()->count();

        return view('livewire.tenant.setup-checklist', [
            'dismissed' => (bool) $settings->get('onboarding.checklist_dismissed', false),
            'steps' => [
                ['label' => __('Restaurant registered'), 'done' => true, 'detail' => $this->tenant()->name],
                ['label' => __('Primary branch created'), 'done' => $primaryBranch !== null, 'detail' => $primaryBranch?->name],
                ['label' => __('Draft menu created'), 'done' => $draftMenus > 0, 'detail' => __('Menus: :count', ['count' => $draftMenus])],
                ['label' => __('Approval by MezaPlus'), 'done' => $this->tenant()->isActive(), 'detail' => $this->tenant()->status->label()],
                ['label' => __('Add menu items'), 'done' => false, 'detail' => __('Coming soon')],
                ['label' => __('Generate QR codes'), 'done' => false, 'detail' => __('Coming soon')],
                ['label' => __('Publish your menu'), 'done' => false, 'detail' => __('Coming soon')],
            ],
        ]);
    }
}
