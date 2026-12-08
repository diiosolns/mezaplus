<?php

namespace App\Models\Platform;

use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.1 support_ticket_messages (ADR-0021 §16): text only; author_side is restaurant or platform.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $ticket_id
 * @property int|null $user_id
 * @property string $author_side
 * @property string $message
 */
class SupportTicketMessage extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
