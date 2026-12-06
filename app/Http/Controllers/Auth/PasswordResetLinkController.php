<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Always returns the same message whether or not the address exists, so the form
     * cannot be used to discover accounts. Broker-level throttling still applies.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:191']]);

        Password::sendResetLink(['email' => strtolower(trim((string) $request->input('email')))]);

        return back()->with('status', __('If an account exists for that email address, we have emailed a password reset link.'));
    }
}
