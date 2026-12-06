<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/** ULID public identifier used in URLs instead of the internal BIGINT id (ADR-0003). */
trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function (self $model): void {
            $model->public_id ??= (string) Str::ulid();
        });
    }
}
