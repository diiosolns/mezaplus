<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(PlatformSettingsService $settings): View
    {
        return view('platform.dashboard', ['contact' => $settings->contactDetails()]);
    }
}
