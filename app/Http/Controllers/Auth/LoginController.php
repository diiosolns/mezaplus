<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Domain\AuthenticationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Access\AuthenticationService;
use App\Services\Access\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, AuthenticationService $auth, TwoFactorService $twoFactor): RedirectResponse
    {
        $data = $request->toData();
        try {
            $user = $auth->verifyCredentials($data);
        } catch (AuthenticationFailed $e) {
            $message = $e->getMessage() === 'auth.throttle'
                ? __('auth.throttle', ['seconds' => $e->retryAfter, 'minutes' => (int) ceil($e->retryAfter / 60)])
                : __($e->getMessage());

            throw ValidationException::withMessages(['email' => $message]);
        }

        // Second step (ADR-0022 §1): the password was right, but the session is not signed in
        // until the authenticator code is given. The pending sign-in expires after 5 minutes.
        if ($twoFactor->enabled($user)) {
            $request->session()->regenerate();
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'id' => $user->id, 'remember' => $data->remember, 'expires' => now()->addMinutes(5)->getTimestamp(), 'failures' => 0,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        $auth->login($user, $data->remember);
        $request->session()->regenerate();

        return redirect()->intended(route('account.dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
