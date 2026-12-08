<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\Access\OwnershipProtected;
use App\Http\Controllers\Controller;
use App\Services\Access\TwoFactorService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Account → Security (ADR-0022 §1): turn two-step sign-in on or off and renew recovery codes.
 * The page asks for the password (password.confirm); changes need it confirmed in the last 15 minutes. The secret
 * being set up lives only in the session until the first code is confirmed.
 */
class SecurityController extends Controller implements HasMiddleware
{
    private const SETUP_KEY = 'two_factor.setup_secret';

    /** Changes need the password confirmed within this many seconds. */
    public const CONFIRM_SECONDS = 900;

    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public static function middleware(): array
    {
        return [new Middleware(static function (Request $request, Closure $next) {
            $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
            if (time() - $confirmedAt > self::CONFIRM_SECONDS) {
                // A POST cannot be replayed through the confirm page: start again from the page.
                $request->session()->forget('auth.password_confirmed_at');

                return redirect()->route('account.security');
            }

            return $next($request);
        }, except: ['show'])];
    }

    public function show(Request $request): View
    {
        $user = $request->user();
        $secret = $request->session()->get(self::SETUP_KEY);
        $uri = is_string($secret) ? $this->twoFactor->provisioningUri($user, $secret) : null;

        return view('account.security', [
            'enabled' => $this->twoFactor->enabled($user),
            'required' => $this->twoFactor->required($user),
            'setupSecret' => is_string($secret) ? trim(chunk_split($secret, 4, ' ')) : null,
            'setupQr' => $uri !== null ? $this->twoFactor->qrSvg($uri) : null,
            'remaining' => $this->twoFactor->remainingRecoveryCodes($user),
            'recoveryCodes' => $request->session()->get('two_factor.recovery_codes'),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        if (! $this->twoFactor->enabled($request->user())) {
            $request->session()->put(self::SETUP_KEY, $this->twoFactor->newSecret());
        }

        return redirect()->route('account.security');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $secret = $request->session()->get(self::SETUP_KEY);
        if (! is_string($secret)) {
            return redirect()->route('account.security')->with('error', __('Start the set-up again.'));
        }
        $codes = $this->twoFactor->confirm($request->user(), $secret, (string) $request->input('code'));
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => __('That code is not valid. Check the time on your phone and try the current code.')]);
        }
        $request->session()->forget(self::SETUP_KEY);
        $request->session()->regenerate();

        return redirect()->route('account.security')
            ->with('status', __('Two-step sign-in is on.'))
            ->with('two_factor.recovery_codes', $codes);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SETUP_KEY);

        return redirect()->route('account.security');
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        abort_unless($this->twoFactor->enabled($request->user()), 404);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());

        return redirect()->route('account.security')
            ->with('status', __('New recovery codes created. The old ones no longer work.'))
            ->with('two_factor.recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        try {
            $this->twoFactor->disable($request->user());
        } catch (OwnershipProtected $e) {
            return redirect()->route('account.security')->with('error', $e->getMessage());
        }

        return redirect()->route('account.security')->with('status', __('Two-step sign-in is off.'));
    }
}
