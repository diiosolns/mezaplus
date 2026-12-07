<?php

namespace App\Exceptions\Billing;

use RuntimeException;

/** A plan limit (SRS §11.3 *.limit feature) would be exceeded. */
final class QuotaExceeded extends RuntimeException
{
    public function __construct(public readonly string $feature, public readonly int $limit)
    {
        parent::__construct(__('Your plan allows :limit :what. Upgrade your plan or remove some first.', [
            'limit' => $limit,
            'what' => self::noun($feature),
        ]));
    }

    private static function noun(string $feature): string
    {
        return match ($feature) {
            'branches.limit' => __('active branches'),
            'employees.limit' => __('employees (including open invitations)'),
            'menu_items.limit' => __('menu items'),
            'qr_codes.limit' => __('QR codes'),
            'campaigns.limit' => __('active campaigns'),
            default => $feature,
        };
    }
}
