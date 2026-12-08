<?php

namespace App\Models\Analytics;

use App\Enums\Analytics\ExportFormat;
use App\Enums\Analytics\ExportStatus;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A queued report export (ADR-0021 §8). tenant_id is NULL for platform reports, so this model
 * is not tenant-scoped: it is always read through its owner (user_id) and, for restaurant
 * reports, its tenant_id.
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property string $public_id
 * @property int $user_id
 * @property string $report
 * @property ExportFormat $format
 * @property array<string, mixed> $filters
 * @property ExportStatus $status
 * @property int|null $row_count
 * @property string|null $file_path
 * @property int|null $file_size
 * @property string|null $error
 * @property Carbon|null $completed_at
 * @property Carbon $expires_at
 */
class ReportExport extends Model
{
    use HasPublicId;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'format' => ExportFormat::class,
            'status' => ExportStatus::class,
            'filters' => 'array',
            'row_count' => 'integer',
            'file_size' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function downloadable(): bool
    {
        return $this->status === ExportStatus::Ready && $this->expires_at->isFuture() && $this->file_path !== null;
    }
}
