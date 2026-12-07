<?php

namespace App\Enums\Billing;

enum FeatureType: string
{
    /** On/off (`*.enabled`, `analytics.advanced`, …). */
    case Boolean = 'boolean';
    /** Countable quota (`*.limit`); usage_limit NULL = unlimited. */
    case Limit = 'limit';
}
