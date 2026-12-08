<?php

namespace App\Models\Notification;

use App\Enums\Customer\VerificationChannel;
use App\Enums\Notification\NotificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SRS §07.8 notification_logs (ADR-0019 §15): the outcome of each message, never its content or
 * a code; the address only masked. tenant_id is NULL for platform messages, so this model is
 * not tenant-scoped: always filter by tenant_id when reading it for a restaurant.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property string $recipient_type
 * @property int|null $recipient_id
 * @property VerificationChannel $channel
 * @property string $purpose
 * @property string|null $destination_hint
 * @property NotificationStatus $status
 * @property string|null $provider
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class NotificationLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'channel' => VerificationChannel::class,
            'status' => NotificationStatus::class,
            'sent_at' => 'datetime',
        ];
    }
}
