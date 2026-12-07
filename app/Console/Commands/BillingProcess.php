<?php

namespace App\Console\Commands;

use App\Jobs\Billing\ProcessSubscriptionsJob;
use App\Jobs\Billing\SendSubscriptionRemindersJob;
use Illuminate\Console\Command;

/** Runs the billing jobs now, in this process (operations/troubleshooting). */
class BillingProcess extends Command
{
    protected $signature = 'mezaplus:billing:process {--reminders : Also send due reminder emails}';

    protected $description = 'Issue due renewal invoices, apply scheduled downgrades and update subscription statuses now';

    public function handle(): int
    {
        ProcessSubscriptionsJob::dispatchSync();
        $this->info('Subscriptions processed.');

        if ($this->option('reminders')) {
            SendSubscriptionRemindersJob::dispatchSync();
            $this->info('Reminders processed.');
        }

        return self::SUCCESS;
    }
}
