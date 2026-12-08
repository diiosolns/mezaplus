<?php

namespace App\Jobs\Customer;

use App\Enums\Customer\CustomerStatus;
use App\Models\Customer\Customer;
use App\Models\Tenancy\Tenant;
use App\Services\Customer\CustomerPrivacyService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Daily retention (ADR-0019 §8): erases customers with no activity for
 * `customers.retention.inactive_months` (default 24; null or 0 turns it off), restaurant by
 * restaurant inside an explicit tenant context.
 */
class EraseInactiveCustomersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(TenantContext $context, CustomerPrivacyService $privacy): int
    {
        $tenantIds = Customer::acrossTenants()->where('status', '!=', CustomerStatus::Erased->value)
            ->distinct()->orderBy('tenant_id')->pluck('tenant_id');

        $erased = 0;
        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::query()->find($tenantId);
            if ($tenant !== null) {
                $erased += $context->run($tenant, fn (): int => $privacy->eraseInactive());
            }
        }

        return $erased;
    }
}
