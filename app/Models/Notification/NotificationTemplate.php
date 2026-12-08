<?php

namespace App\Models\Notification;

use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.8 notification_templates (ADR-0021 §19): platform-wide templates (tenant_id NULL)
 * per event and language. Not tenant-scoped; per-restaurant templates are postponed.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property string $channel
 * @property string $event_code
 * @property string $locale
 * @property string $subject
 * @property string $content
 * @property int|null $updated_by
 */
class NotificationTemplate extends Model
{
    protected $guarded = ['*'];
}
