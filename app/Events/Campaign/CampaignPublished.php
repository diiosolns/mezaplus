<?php

namespace App\Events\Campaign;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A campaign's visibility changed (SRS §10 "CampaignPublished → refresh campaign cache"):
 * published, paused, resumed, ended, archived or edited while published. Dispatched after
 * commit; $change says which.
 */
final class CampaignPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $campaignId,
        public readonly string $change,
    ) {}
}
