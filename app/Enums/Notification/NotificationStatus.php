<?php

namespace App\Enums\Notification;

/** SRS §07.8 notification_logs.status. "skipped": nothing was sent on purpose (no channel, blocked customer). */
enum NotificationStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
