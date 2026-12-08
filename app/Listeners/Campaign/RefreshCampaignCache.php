<?php

namespace App\Listeners\Campaign;

use App\Events\Campaign\CampaignPublished;
use App\Services\Campaign\CampaignSelectionService;

/** SRS §10 "CampaignPublished → refresh campaign cache". */
final class RefreshCampaignCache
{
    public function handle(CampaignPublished $event): void
    {
        CampaignSelectionService::forget($event->tenantId);
    }
}
