<?php

namespace App\Http\Controllers\Onboarding;

use App\Exceptions\Access\AlreadyMember;
use App\Exceptions\Access\InvitationRecipientMismatch;
use App\Exceptions\Access\InvitationUnavailable;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Access\EmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Employee invitation acceptance (ADR-0013). The token is only ever compared as a hash.
 * Invalid, expired, used and revoked tokens all show the same page, so the page cannot be
 * used to probe tokens. Responses are not cached and send no referrer.
 */
class InvitationController extends Controller
{
    public function __construct(private readonly EmployeeService $employees) {}

    public function show(Request $request, string $token): Response
    {
        $found = $this->employees->findUsable($token);

        if ($found === null) {
            return $this->private(response()->view('invitations.invalid', [], 410));
        }

        $user = $request->user();
        if ($user === null) {
            // After signing in, come back here.
            $request->session()->put('url.intended', route('invitations.show', ['token' => $token]));
        }

        return $this->private(response()->view('invitations.show', [
            'token' => $token,
            'invitation' => $found['invitation'],
            'tenant' => $found['tenant'],
            'user' => $user,
            'accountExists' => $user === null && User::query()->where('email', strtolower($found['invitation']->email))->exists(),
        ]));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        try {
            $membership = $this->employees->accept($token, $request->user());
        } catch (InvitationUnavailable|InvitationRecipientMismatch|AlreadyMember $e) {
            return redirect()->route('invitations.show', ['token' => $token])->with('error', $e->getMessage());
        }

        return $this->afterJoining($request, $membership->tenant->slug, $membership->tenant->isActive());
    }

    public function register(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'accept_terms' => ['accepted'],
        ], ['accept_terms.accepted' => __('Please accept the terms to continue.')]);

        try {
            $user = $this->employees->registerAndAccept($token, trim($validated['name']), $validated['password'], app()->getLocale());
        } catch (InvitationUnavailable|InvitationRecipientMismatch|AlreadyMember $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $tenant = $user->activeMemberships()->with('tenant')->latest('id')->first()?->tenant;

        return $tenant !== null
            ? $this->afterJoining($request, $tenant->slug, $tenant->isActive())
            : redirect()->route('account.restaurants.index');
    }

    private function afterJoining(Request $request, string $slug, bool $active): RedirectResponse
    {
        $request->session()->forget('url.intended');
        $request->session()->put((string) config('tenancy.session_key'), $slug);

        return $active
            ? redirect()->route('tenant.dashboard', ['tenant' => $slug])->with('status', __('Welcome to the team!'))
            : redirect()->route('account.restaurants.index')->with('status', __('You have joined the restaurant. Its workspace opens once MezaPlus approves it.'));
    }

    private function private(Response $response): Response
    {
        return $response
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }
}
