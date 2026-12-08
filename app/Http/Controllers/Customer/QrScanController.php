<?php

namespace App\Http\Controllers\Customer;

use App\Enums\Qr\QrCodeType;
use App\Http\Controllers\Controller;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Campaign\CampaignSelectionService;
use App\Services\Menu\MenuAvailabilityService;
use App\Services\Qr\PublicPortal;
use App\Services\Qr\QRCodeService;
use App\Services\Qr\ScanTrackingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /q/{token} (SRS §04 QR resolution): token → restaurant, branch, table → validate →
 * record the scan → resolve the active menu → redirect to the mobile page. The redirect is
 * always built from route names (no stored URLs, no open redirect). Unknown and inactive
 * tokens get the same 404 page; tracking failures never block the redirect.
 */
class QrScanController extends Controller
{
    public function __invoke(Request $request, string $token, QRCodeService $codes, PublicPortal $portal, ScanTrackingService $tracking, MenuAvailabilityService $availability, CampaignSelectionService $selection): Response
    {
        $code = $codes->resolve($token);
        $tenant = $code?->tenant;

        if ($code === null || ! $code->isActive() || $tenant === null || ! $tenant->isActive() || ! $code->type->isEnabled()) {
            return $this->unavailable($request, 404);
        }

        $portal->enter($tenant, 'qr_token');
        $portal->locale($request, $tenant);
        $tracking->recordScan($code, $request);

        // Feedback codes (ADR-0021 §12): the feedback form, also while the menu is hidden by the plan, for the code's branch if any.
        if ($code->type === QrCodeType::Feedback) {
            $branch = $code->branch_id !== null ? Branch::query()->find($code->branch_id) : null;

            return redirect()->to(route('customer.feedback', ['restaurant' => $tenant->slug, 'qr' => $code->public_token] + PublicPortal::query($branch)), 302)
                ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
        }

        if (! $portal->visible($tenant)) {
            return $this->unavailable($request, 503, $tenant);
        }

        // Loyalty codes (ADR-0020 §17): the restaurant's loyalty page.
        if ($code->type === QrCodeType::Loyalty) {
            return redirect()->to(route('customer.loyalty', ['restaurant' => $tenant->slug]), 302)
                ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
        }

        // Offer codes (ADR-0018 §16): the offer while it runs, otherwise the menu.
        if ($code->campaign_id !== null) {
            $offer = $selection->availableOffers($tenant, null, now())->firstWhere('id', $code->campaign_id);
            if ($offer !== null) {
                return redirect()->to(route('customer.offers.show', ['restaurant' => $tenant->slug, 'campaign' => $offer->public_id]), 302)
                    ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
            }
        }

        $branch = $code->branch_id !== null ? Branch::query()->find($code->branch_id) : $portal->branch($request, $tenant);
        $query = PublicPortal::query($branch);
        $menus = $availability->resolve($tenant, $branch, now());

        $target = $menus->count() === 1
            ? route('customer.menu', ['restaurant' => $tenant->slug, 'menu' => $menus->first()->public_id] + $query)
            : route('customer.menus', ['restaurant' => $tenant->slug] + $query);

        return redirect()->to($target, 302)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }

    private function unavailable(Request $request, int $status, ?Tenant $restaurant = null): Response
    {
        return response()->view('customer.unavailable', ['restaurant' => $restaurant, 'status' => $status], $status)
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store']);
    }
}
