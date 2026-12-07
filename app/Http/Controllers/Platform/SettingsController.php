<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.settings.manage');

        return view('platform.settings.index', [
            'paymentInstructions' => (string) app(PlatformSettingsService::class)->get('billing.payment_instructions', ''),
        ]);
    }
}
