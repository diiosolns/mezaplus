<?php

namespace App\Listeners\Platform;

use App\Events\Platform\ContactInquirySubmitted;
use App\Notifications\Platform\ContactInquiryReceived;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Emails the platform support address (from platform settings) about a new inquiry.
 * Queued on the database queue; with MAIL_MAILER=log nothing leaves the server.
 */
class NotifySupportOfContactInquiry implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(private readonly PlatformSettingsService $settings) {}

    public function handle(ContactInquirySubmitted $event): void
    {
        Notification::route('mail', $this->settings->contactDetails()->email)
            ->notify(new ContactInquiryReceived($event->inquiry));
    }
}
