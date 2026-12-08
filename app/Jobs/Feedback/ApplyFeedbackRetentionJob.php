<?php

namespace App\Jobs\Feedback;

use App\Models\Feedback\CustomerFeedback;
use App\Models\Tenancy\Tenant;
use App\Services\Feedback\FeedbackService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily feedback retention (ADR-0021 §21): after 24 months the comment, the replies and every
 * link to a person are removed; the anonymous rating stays for the reports.
 */
class ApplyFeedbackRetentionJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(TenantContext $context, FeedbackService $feedback): int
    {
        $cutoff = now()->subMonths((int) config('operations.feedback_retention_months', 24));
        $tenantIds = CustomerFeedback::acrossTenants()->where('submitted_at', '<', $cutoff)->distinct()->orderBy('tenant_id')->pluck('tenant_id');
        $done = 0;
        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::query()->find($tenantId);
            if ($tenant !== null) {
                $done += $context->run($tenant, fn (): int => $feedback->applyRetention());
            }
        }

        return $done;
    }
}
