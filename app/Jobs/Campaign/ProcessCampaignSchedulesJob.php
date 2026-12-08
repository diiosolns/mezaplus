<?php

namespace App\Jobs\Campaign;

use App\Enums\Campaign\CampaignStatus;
use App\Models\Campaign\Campaign;
use App\Models\Tenancy\Tenant;
use App\Services\Campaign\CampaignService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Every minute (routes/console.php, ADR-0018 §12): starts scheduled campaigns whose start has
 * passed and ends campaigns whose end has passed, restaurant by restaurant with an explicit
 * tenant context. Customers never wait for it: the services check the dates themselves.
 */
class ProcessCampaignSchedulesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public function handle(CampaignService $campaigns): void
    {
        $now = now();
        $tenantIds = Campaign::acrossTenants()->whereIn('status', CampaignStatus::countedValues())
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('status', CampaignStatus::Scheduled->value)->where('starts_at', '<=', $now))
                ->orWhere(fn ($e) => $e->whereNotNull('ends_at')->where('ends_at', '<=', $now)))
            ->distinct()->pluck('tenant_id');

        foreach (Tenant::query()->whereIn('id', $tenantIds)->get() as $tenant) {
            try {
                $campaigns->processSchedules($tenant, $now);
            } catch (Throwable $e) {
                Log::error('campaign.schedule_failed', ['tenant_id' => $tenant->id, 'error' => $e->getMessage()]);
                report($e);
            }
        }
    }
}
