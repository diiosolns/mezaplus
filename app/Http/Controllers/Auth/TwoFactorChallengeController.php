<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Access\AuthenticationService;
use App\Services\Access\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Second sign-in step (ADR-0022 §1): a 6-digit code from the authenticator app or a recovery
 * code. Five wrong answers end the pending sign-in (the password must be entered again); the
 * route is also throttled per pending account and IP.
 */
class TwoFactorChallengeController extends Controller
{
    public const SESSION_KEY = 'login.two_factor';

    public const MAX_FAILURES = 5;

    public function create(Request $request): View|RedirectResponse
    {
        if ($this->pending($request) === null) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorService $twoFactor, AuthenticationService $auth): RedirectResponse
    {
        $pending = $this->pending($request);
        if ($pending === null) {
            return redirect()->route('login')->with('error', __('Your sign-in expired. Please enter your password again.'));
        }
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $user = User::query()->find($pending['id']);
        if ($user === null || ! $user->isActive() || ! $twoFactor->verifyChallenge($user, (string) $request->input('code'))) {
            $pending['failures']++;
            if ($pending['failures'] >= self::MAX_FAILURES) {
                $request->session()->forget(self::SESSION_KEY);

                return redirect()->route('login')->with('error', __('Too many wrong codes. Please sign in again.'));
            }
            $request->session()->put(self::SESSION_KEY, $pending);

            throw ValidationException::withMessages(['code' => __('That code is not valid. Try the current code from your app or one of your recovery codes.')]);
        }

        $request->session()->forget(self::SESSION_KEY);
        $auth->login($user, (bool) $pending['remember']);
        $request->session()->regenerate();

        return redirect()->intended(route('account.dashboard', absolute: false));
    }

    /** @return array{id: int, remember: bool, expires: int, failures: int}|null */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! is_array($pending) || ! isset($pending['id'], $pending['expires']) || $pending['expires'] < now()->getTimestamp()) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        return $pending;
    }
}
