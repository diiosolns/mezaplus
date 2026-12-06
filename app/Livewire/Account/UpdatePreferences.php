<?php

namespace App\Livewire\Account;

use App\Enums\ThemePreference;
use App\Http\Controllers\Preferences\ThemeController;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Services\Access\ProfileService;
use App\Support\Locales;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class UpdatePreferences extends Component
{
    public string $locale = 'en';

    public string $theme = 'auto';

    public function mount(): void
    {
        $user = $this->user();
        $this->locale = $user->locale ?? app()->getLocale();
        $this->theme = $user->theme?->value ?? 'auto';
    }

    public function save(ProfileService $profiles): void
    {
        $validated = $this->validate([
            'locale' => ['required', Rule::in(Locales::codes())],
            'theme' => ['required', Rule::enum(ThemePreference::class)],
        ]);

        $profiles->updatePreferences($this->user(), $validated['locale'], ThemePreference::from($validated['theme']));

        session()->put(SetLocale::SESSION_KEY, $validated['locale']);
        Cookie::queue(ThemeController::COOKIE, $validated['theme'], 60 * 24 * 365);

        // Full reload so the new language and theme apply to the whole page.
        $this->redirectRoute('account.profile');
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render(): View
    {
        return view('livewire.account.update-preferences', ['locales' => Locales::supported()]);
    }
}
