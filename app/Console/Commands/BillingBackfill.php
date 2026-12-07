<?php

namespace App\Console\Commands;

use App\Models\Billing\SubscriptionPlan;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\SubscriptionService;
use Illuminate\Console\Command;

/**
 * One-off upgrade step for Phase 04 (ADR-0014 decision 15): every restaurant created before
 * billing existed gets a trial on the default plan. Idempotent — restaurants that already
 * have a subscription are skipped. Without a subscription a restaurant counts as restricted.
 */
class BillingBackfill extends Command
{
    protected $signature = 'mezaplus:billing:backfill {--plan= : Plan code (default: billing.default_plan)} {--dry-run : Only list what would change}';

    protected $description = 'Start a trial subscription for restaurants that have none (one-off upgrade)';

    public function handle(SubscriptionService $subscriptions): int
    {
        $code = (string) ($this->option('plan') ?: config('billing.default_plan', 'business'));
        $plan = SubscriptionPlan::query()->where('code', $code)->first();

        if ($plan === null || ! $plan->isAvailable()) {
            $this->error("Plan [{$code}] does not exist or is archived. Run: php artisan db:seed --class=ProductionSeeder --force");

            return self::FAILURE;
        }

        $tenants = Tenant::query()->whereDoesntHave('subscription')->orderBy('id')->get();

        if ($tenants->isEmpty()) {
            $this->info('Every restaurant already has a subscription: nothing to do.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            if ($this->option('dry-run')) {
                $this->line("Would start a {$plan->trial_days}-day {$plan->name} trial for {$tenant->slug}.");

                continue;
            }

            $subscriptions->startTrial($tenant, $plan);
            $this->info("Started a {$plan->trial_days}-day {$plan->name} trial for {$tenant->slug}.");
        }

        return self::SUCCESS;
    }
}
