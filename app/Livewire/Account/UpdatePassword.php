<?php

namespace App\Livewire\Account;

use App\Models\User;
use App\Services\Access\ProfileService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class UpdatePassword extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(ProfileService $profiles): void
    {
        /** @var User $user */
        $user = Auth::user();
        $key = 'password-update:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'current_password' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => 1]),
            ]);
        }

        RateLimiter::hit($key, 60);

        $validated = $this->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $profiles->updatePassword($user, $validated['password']);
        RateLimiter::clear($key);

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->resetValidation();
        session()->flash('password-status', __('Password updated.'));
    }

    public function render(): View
    {
        return view('livewire.account.update-password');
    }
}
