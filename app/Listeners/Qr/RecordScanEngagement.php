<?php

namespace App\Listeners\Qr;

use App\Enums\Qr\EngagementEventType;
use App\Events\Qr\QRCodeScanned;
use App\Models\Qr\EngagementEvent;
use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Records the scan as an engagement event (SRS §10). Never throws: tracking must not break browsing. */
final class RecordScanEngagement
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(QRCodeScanned $event): void
    {
        try {
            $tenant = Tenant::query()->find($event->tenantId);
            if ($tenant === null) {
                return;
            }

            $this->context->run($tenant, function () use ($event): void {
                $row = new EngagementEvent;
                $row->forceFill([
                    'visitor_id' => $event->visitorId,
                    'branch_id' => $event->branchId,
                    'event_type' => EngagementEventType::QrScan,
                    'subject_type' => 'qr_code',
                    'subject_id' => $event->qrCodeId,
                    'occurred_at' => now(),
                ])->save();
            });
        } catch (Throwable $e) {
            Log::warning('qr.scan_engagement_failed', ['qr_code_id' => $event->qrCodeId, 'error' => $e->getMessage()]);
        }
    }
}
