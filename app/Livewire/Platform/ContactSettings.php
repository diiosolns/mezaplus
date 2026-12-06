<?php

namespace App\Livewire\Platform;

use App\DTOs\Platform\ContactDetails;
use App\Models\User;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Platform owner edits the public MezaPlus contact details (marketing site, emails).
 * Authorization is re-checked on every action, not only on page load.
 */
class ContactSettings extends Component
{
    public string $phone = '';

    public string $email = '';

    public function mount(PlatformSettingsService $settings): void
    {
        $this->authorize('platform.settings.manage');

        $contact = $settings->contactDetails();
        $this->phone = $contact->phone;
        $this->email = $contact->email;
    }

    public function save(PlatformSettingsService $settings): void
    {
        $this->authorize('platform.settings.manage');

        $validated = $this->validate(PlatformSettingsService::contactRules());

        /** @var User $actor */
        $actor = Auth::user();

        $details = new ContactDetails(
            phone: PlatformSettingsService::normalisePhone($validated['phone']),
            email: strtolower(trim($validated['email'])),
        );

        $settings->updateContactDetails($details, $actor);

        $this->phone = $details->phone;
        $this->email = $details->email;

        $this->resetValidation();
        session()->flash('contact-status', __('Contact details saved.'));
    }

    public function render(): View
    {
        return view('livewire.platform.contact-settings');
    }
}
