<?php

namespace App\Services\Qr;

use App\Enums\Qr\DeviceType;
use App\Enums\Qr\EngagementEventType;
use App\Events\Qr\QRCodeScanned;
use App\Models\Qr\EngagementEvent;
use App\Models\Qr\QrCode;
use App\Models\Qr\QrScanEvent;
use App\Models\Qr\VisitorSession;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * SRS §10 ScanTrackingService (ADR-0017 §11–13): privacy-conscious scans, visits and views.
 *
 * - The browser carries one random first-party cookie; the database keeps only an HMAC of it
 *   per restaurant (visitor_sessions.public_id), so visitors cannot be linked across
 *   restaurants. No IP address, user agent or search words are stored; the device type is a
 *   coarse class. Bots are ignored. With DNT or GPC no cookie is set and only anonymous
 *   scans are counted.
 * - A scan (qr_scan_events) is not a visit: a visit (engagement event) starts with a new
 *   visitor or after 30 idle minutes.
 * - Once the browser's visitor session is linked to a verified customer (ADR-0019 §12), scans
 *   and events carry the customer too.
 * - Every method swallows its own failures: tracking must never break browsing.
 */
class ScanTrackingService
{
    public function __construct(private readonly TenantContext $context) {}

    public function recordScan(QrCode $code, Request $request): void
    {
        $this->safely('qr.scan_tracking_failed', function () use ($code, $request): void {
            $device = DeviceType::fromUserAgent($request->userAgent());
            if ($device === DeviceType::Bot) {
                return;
            }

            $tenant = $code->tenant;
            $this->context->run($tenant, function () use ($tenant, $code, $request, $device): void {
                DB::transaction(function () use ($tenant, $code, $request, $device): void {
                    $visitor = $this->visitor($tenant, $request, $device, $code->branch_id);

                    $scan = new QrScanEvent;
                    $scan->forceFill([
                        'qr_code_id' => $code->id,
                        'branch_id' => $code->branch_id,
                        'table_id' => $code->table_id,
                        'visitor_id' => $visitor?->id,
                        'customer_id' => $visitor?->customer_id,
                        'device_type' => $device,
                        'scanned_at' => now(),
                    ])->save();

                    QRCodeScanned::dispatch($tenant->id, $code->id, $scan->id, $code->branch_id, $visitor?->id);
                });
            });
        });
    }

    /** A page view (menu or item) by a public visitor. */
    public function recordView(Tenant $tenant, ?Branch $branch, EngagementEventType $type, string $subjectType, int $subjectId, Request $request): void
    {
        $this->safely('qr.view_tracking_failed', function () use ($tenant, $branch, $type, $subjectType, $subjectId, $request): void {
            $device = DeviceType::fromUserAgent($request->userAgent());
            if ($device === DeviceType::Bot) {
                return;
            }

            $this->context->run($tenant, function () use ($tenant, $branch, $type, $subjectType, $subjectId, $request, $device): void {
                $visitor = $this->visitor($tenant, $request, $device, $branch?->id);
                $this->event($type, $visitor?->id, $branch?->id, $subjectType, $subjectId, $visitor?->customer_id);
            });
        });
    }

    /**
     * Offers shown in a list (ADR-0021 §1 offer.impressions): one event per offer listed,
     * at most 50, recorded server-side when the list is rendered.
     *
     * @param  list<int>  $campaignIds
     */
    public function recordImpressions(Tenant $tenant, ?Branch $branch, array $campaignIds, Request $request): void
    {
        $campaignIds = array_slice(array_values(array_unique($campaignIds)), 0, 50);
        if ($campaignIds === []) {
            return;
        }
        $this->safely('qr.impression_tracking_failed', function () use ($tenant, $branch, $campaignIds, $request): void {
            $device = DeviceType::fromUserAgent($request->userAgent());
            if ($device === DeviceType::Bot) {
                return;
            }
            $this->context->run($tenant, function () use ($tenant, $branch, $campaignIds, $request, $device): void {
                $visitor = $this->visitor($tenant, $request, $device, $branch?->id);
                $now = now();
                EngagementEvent::query()->insert(array_map(fn (int $id): array => [
                    'tenant_id' => $tenant->id, 'visitor_id' => $visitor?->id, 'customer_id' => $visitor?->customer_id,
                    'branch_id' => $branch?->id, 'event_type' => EngagementEventType::OfferImpression->value,
                    'subject_type' => 'campaign', 'subject_id' => $id, 'occurred_at' => $now,
                ], $campaignIds));
            });
        });
    }

    /**
     * This browser's existing visitor session at the restaurant, without creating one or
     * recording anything (used to link a claimed voucher). Null when tracking is not allowed.
     */
    public function currentVisitorId(Tenant $tenant, Request $request): ?int
    {
        try {
            $token = (string) $request->cookie((string) config('qr.visitor_cookie'), '');
            if (! self::trackingAllowed($request) || preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
                return null;
            }
            $publicId = hash_hmac('sha256', $token.'|'.$tenant->id, (string) config('app.key'));

            return $this->context->run($tenant, fn (): ?int => VisitorSession::query()->where('public_id', $publicId)->value('id'));
        } catch (Throwable $e) {
            Log::warning('qr.visitor_lookup_failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public static function trackingAllowed(Request $request): bool
    {
        return $request->header('DNT') !== '1' && $request->header('Sec-GPC') !== '1';
    }

    /**
     * Finds or starts this browser's visitor session at the restaurant and records a visit
     * when it is new or was idle. Returns null when tracking is not allowed.
     */
    private function visitor(Tenant $tenant, Request $request, DeviceType $device, ?int $branchId): ?VisitorSession
    {
        if (! self::trackingAllowed($request)) {
            return null;
        }

        $name = (string) config('qr.visitor_cookie');
        $token = (string) $request->cookie($name, '');
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            $token = Str::random(40);
        }

        $days = (int) config('qr.visitor_days', 90);
        Cookie::queue(Cookie::make($name, $token, $days * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax'));

        $publicId = hash_hmac('sha256', $token.'|'.$tenant->id, (string) config('app.key'));
        $now = now();
        $idle = (int) config('qr.visit_idle_minutes', 30);

        $session = VisitorSession::query()->where('public_id', $publicId)->first();
        $newVisit = $session === null || $session->last_seen_at->lt($now->copy()->subMinutes($idle)) || $session->expires_at->lt($now);

        if ($session === null) {
            $session = new VisitorSession;
            $session->forceFill(['public_id' => $publicId, 'device_type' => $device, 'first_seen_at' => $now]);
        }
        $session->forceFill(['last_seen_at' => $now, 'expires_at' => $now->copy()->addDays($days)]);

        try {
            $session->save();
        } catch (UniqueConstraintViolationException) {
            // Two first requests of one browser at once: use the row the other one created.
            $session = VisitorSession::query()->where('public_id', $publicId)->firstOrFail();
            $newVisit = false;
        }

        if ($newVisit) {
            $this->event(EngagementEventType::Visit, $session->id, $branchId, null, null, $session->customer_id);
        }

        return $session;
    }

    private function event(EngagementEventType $type, ?int $visitorId, ?int $branchId, ?string $subjectType, ?int $subjectId, ?int $customerId = null): void
    {
        $event = new EngagementEvent;
        $event->forceFill([
            'visitor_id' => $visitorId,
            'customer_id' => $customerId,
            'branch_id' => $branchId,
            'event_type' => $type,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'occurred_at' => now(),
        ])->save();
    }

    private function safely(string $log, \Closure $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning($log, ['error' => $e->getMessage()]);
        }
    }
}
