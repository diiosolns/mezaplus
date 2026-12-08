<?php

namespace App\Enums\Analytics;

/** report_exports.status (ADR-0021 §8). */
enum ExportStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Ready = 'ready';
    case Failed = 'failed';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Waiting'),
            self::Running => __('Preparing'),
            self::Ready => __('Ready'),
            self::Failed => __('Failed'),
            self::Expired => __('Expired'),
        };
    }
}
