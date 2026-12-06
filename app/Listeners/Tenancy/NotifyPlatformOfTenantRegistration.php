<?php

namespace App\Listeners\Tenancy;

use App\Events\Tenancy\TenantRegistered;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Notifications\Platform\TenantRegistrationReceived;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * SRS §10.2 "TenantRegistered → notify platform": emails the platform support address so
 * pending restaurants can be reviewed. Queued; with MAIL_MAILER=log nothing is sent.
 */
class NotifyPlatformOfTenantRegistration implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private readonly PlatformSettingsService $settings) {}

    public function handle(TenantRegistered $event): void
    {
        $tenant = Tenant::query()->find($event->tenantId);
        $owner = User::query()->find($event->ownerId);

        if ($tenant === null || $owner === null) {
            return;
        }

        Notification::route('mail', $this->settings->contactDetails()->email)
            ->notify(new TenantRegistrationReceived($tenant, $owner, $event->source));
    }
}
