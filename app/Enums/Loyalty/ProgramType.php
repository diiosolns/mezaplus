<?php

namespace App\Enums\Loyalty;

/** SRS §06 programmes: points-based and visit-based in the first release (ADR-0020 §1). */
enum ProgramType: string
{
    case Points = 'points';
    case Visits = 'visits';

    public function unit(): UnitType
    {
        return $this === self::Points ? UnitType::Points : UnitType::Stamps;
    }

    /** Plan feature that allows this kind of programme (SRS §11.3). */
    public function feature(): string
    {
        return $this === self::Points ? 'loyalty.points.enabled' : 'loyalty.visits.enabled';
    }

    public function label(): string
    {
        return match ($this) {
            self::Points => __('Points for spending'),
            self::Visits => __('Stamps for visits'),
        };
    }
}
