<?php

namespace App\Http\Controllers\Onboarding;

use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Tenancy\OwnerEmailTaken;
use App\Exceptions\Tenancy\SlugUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\RegisterRestaurantRequest;
use App\Models\Billing\SubscriptionPlan;
use App\Services\Tenancy\TenantRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §03 onboarding: "Owner account / restaurant registration". */
class RegisterRestaurantController extends Controller
{
    public function create(): View
    {
        abort_unless(config('tenancy.registration.enabled'), 404);

        return view('onboarding.register', [
            'businessTypes' => (array) config('tenancy.business_types'),
            'requiresApproval' => (bool) config('tenancy.registration.requires_approval'),
            'plans' => SubscriptionPlan::query()->available()->where('is_public', true)->with('prices')->get(),
        ]);
    }

    public function store(RegisterRestaurantRequest $request, TenantRegistrationService $registration): RedirectResponse
    {
        try {
            $result = $registration->register($request->toData(), $request->user());
        } catch (SlugUnavailable) {
            throw ValidationException::withMessages(['slug' => __('This address is already taken. Please choose another.')]);
        } catch (OwnerEmailTaken) {
            throw ValidationException::withMessages(['owner_email' => __('An account with this email already exists. Sign in first, then add your restaurant.')]);
        } catch (BillingRuleViolation $e) {
            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }

        if ($result->ownerCreated) {
            Auth::login($result->owner);
            $request->session()->regenerate();
        }

        $request->session()->put((string) config('tenancy.session_key'), $result->tenant->slug);

        if (! $result->owner->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('status', __('Your restaurant has been registered. Please verify your email address to continue.'));
        }

        return redirect()->route('tenant.dashboard', $result->tenant)
            ->with('status', __('Your restaurant has been registered.'));
    }
}
