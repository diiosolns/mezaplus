<?php

namespace App\Models\Tenancy;

use App\Enums\Access\BranchScope;
use App\Enums\Tenancy\InvitationStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.2 employee_invitations (tenant-owned, ADR-0013). Only the SHA-256 hash of the
 * token is stored. Written by EmployeeService only (nothing mass assignable).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property string $email
 * @property string|null $phone
 * @property string|null $name
 * @property string|null $job_title
 * @property string $token_hash
 * @property BranchScope $branch_scope
 * @property list<int> $role_ids
 * @property list<int> $branch_ids
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $last_sent_at
 * @property int $send_count
 * @property Carbon|null $accepted_at
 * @property int|null $accepted_by
 * @property int|null $membership_id
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property-read User|null $inviter
 */
class EmployeeInvitation extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $hidden = ['token_hash'];

    protected $attributes = [
        'phone' => null,
        'name' => null,
        'job_title' => null,
        'branch_scope' => 'selected',
        'send_count' => 1,
        'last_sent_at' => null,
        'accepted_at' => null,
        'accepted_by' => null,
        'membership_id' => null,
        'revoked_at' => null,
        'revoked_by' => null,
    ];

    protected function casts(): array
    {
        return [
            'branch_scope' => BranchScope::class,
            'role_ids' => 'array',
            'branch_ids' => 'array',
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'send_count' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function status(): InvitationStatus
    {
        return match (true) {
            $this->accepted_at !== null => InvitationStatus::Accepted,
            $this->revoked_at !== null => InvitationStatus::Revoked,
            $this->expires_at->isPast() => InvitationStatus::Expired,
            default => InvitationStatus::Pending,
        };
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null;
    }

    public function isUsable(): bool
    {
        return $this->status() === InvitationStatus::Pending;
    }

    public function isFor(User $user): bool
    {
        return strtolower($user->email) === strtolower($this->email);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
