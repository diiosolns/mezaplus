<?php

namespace App\Models\Platform;

use App\Enums\Platform\TicketPriority;
use App\Enums\Platform\TicketStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * SRS §07.1 support_tickets (ADR-0021 §16). Tenant-owned: the platform reads them with
 * acrossTenants() and every platform view is audited as support access.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property int|null $created_by
 * @property string $subject
 * @property TicketPriority $priority
 * @property TicketStatus $status
 * @property int|null $assigned_to
 * @property Carbon $last_message_at
 * @property Carbon|null $closed_at
 */
class SupportTicket extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'open', 'priority' => 'normal'];

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'ticket_id')->orderBy('id');
    }
}
