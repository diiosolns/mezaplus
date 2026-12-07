<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Billing\SubscriptionPlan;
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
        return view('marketing.pricing', ['plans' => $this->pricingPlans()]);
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

    /**
     * Live, public plans from the billing catalogue (ADR-0014 decision 16), in the shape the
     * pricing page expects; the SRS §11.3 proposals from config/marketing.php are shown only
     * before the catalogue is seeded.
     *
     * @return list<array<string, mixed>>
     */
    private function pricingPlans(): array
    {
        $plans = SubscriptionPlan::query()->available()->where('is_public', true)->with(['prices', 'planFeatures.feature'])->get();

        if ($plans->isEmpty()) {
            return (array) config('marketing.indicative_plans');
        }

        $highlight = (string) config('billing.default_plan', 'business');

        return $plans->map(function (SubscriptionPlan $plan) use ($highlight): array {
            $f = $plan->featureMap();
            $limit = fn (string $code) => isset($f[$code]) ? ($f[$code]['enabled'] ? $f[$code]['limit'] : 0) : 0;
            $on = fn (string $code): bool => (bool) ($f[$code]['enabled'] ?? false);

            return [
                'code' => $plan->code,
                'name' => $plan->name,
                'monthly_price' => (string) ($plan->priceFor()?->price ?? '0.00'),
                'branches' => $limit('branches.limit'),
                'employees' => $limit('employees.limit'),
                'menu_items' => $limit('menu_items.limit'),
                'qr_codes' => $limit('qr_codes.limit'),
                'active_campaigns' => $on('campaigns.enabled') ? $limit('campaigns.limit') : 0,
                'coupons' => $on('coupons.enabled'),
                'loyalty' => $on('loyalty.points.enabled') || $on('loyalty.visits.enabled'),
                'exports' => $on('reports.export'),
                'branding_analytics' => $on('analytics.advanced') || $on('branding.advanced') ? 'advanced' : 'basic',
                'highlight' => $plan->code === $highlight,
            ];
        })->values()->all();
    }
}
