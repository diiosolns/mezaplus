<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\View\View;

class PageController extends Controller
{
    public function home(): View
    {
        return view('marketing.home');
    }

    public function features(): View
    {
        return view('marketing.features');
    }

    public function pricing(): View
    {
        return view('marketing.pricing', ['plans' => config('marketing.indicative_plans')]);
    }

    public function demo(): View
    {
        return view('marketing.demo');
    }

    public function faq(): View
    {
        return view('marketing.faq');
    }

    public function contact(PlatformSettingsService $settings): View
    {
        return view('marketing.contact', ['contact' => $settings->contactDetails()]);
    }
}
