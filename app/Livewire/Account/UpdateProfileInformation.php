<?php

namespace App\Livewire\Account;

use App\Models\User;
use App\Services\Access\ProfileService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class UpdateProfileInformation extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public function mount(): void
    {
        $user = $this->user();
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = (string) $user->phone;
    }

    public function save(ProfileService $profiles): void
    {
        $user = $this->user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ]{6,18}$/', Rule::unique('users', 'phone')->ignore($user->id)],
        ]);

        $phone = $validated['phone'] ? '+'.preg_replace('/\D+/', '', $validated['phone']) : null;
        $emailChanged = strtolower($validated['email']) !== $user->email;

        $profiles->updateInformation($user, $validated['name'], $validated['email'], $phone);

        $this->email = $user->email;
        $this->phone = (string) $user->phone;

        $this->resetValidation();
        session()->flash('profile-status', $emailChanged
            ? __('Profile saved. We sent a verification link to your new email address.')
            : __('Profile saved.'));
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render(): View
    {
        return view('livewire.account.update-profile-information');
    }
}
