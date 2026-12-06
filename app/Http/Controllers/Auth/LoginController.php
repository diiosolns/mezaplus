<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Domain\AuthenticationFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Access\AuthenticationService;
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

    public function store(LoginRequest $request, AuthenticationService $auth): RedirectResponse
    {
        try {
            $auth->attempt($request->toData());
        } catch (AuthenticationFailed $e) {
            $message = $e->getMessage() === 'auth.throttle'
                ? __('auth.throttle', ['seconds' => $e->retryAfter, 'minutes' => (int) ceil($e->retryAfter / 60)])
                : __($e->getMessage());

            throw ValidationException::withMessages(['email' => $message]);
        }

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
