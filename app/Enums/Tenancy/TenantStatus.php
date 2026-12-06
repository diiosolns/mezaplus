<?php

namespace App\Enums\Tenancy;

/**
 * Restaurant lifecycle (SRS §03 "register, approve, activate, suspend and archive";
 * ADR-0012). Archived is final in Phase 02.
 */
enum TenantStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Active, self::Archived],
            self::Active => [self::Suspended, self::Archived],
            self::Suspended => [self::Active, self::Archived],
            self::Archived => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Staff may use the restaurant workspace. */
    public function allowsWorkspace(): bool
    {
        return $this === self::Active;
    }

    /** Owners may prepare a pending restaurant (dashboard only). */
    public function allowsSetup(): bool
    {
        return $this === self::Active || $this === self::Pending;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending approval'),
            self::Active => __('Active'),
            self::Suspended => __('Suspended'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-yellow-lt',
            self::Active => 'bg-green-lt',
            self::Suspended => 'bg-red-lt',
            self::Archived => 'bg-secondary-lt',
        };
    }

    /** Verb shown on the platform action button that moves a tenant into this status. */
    public function actionLabel(self $from): string
    {
        return match (true) {
            $this === self::Active && $from === self::Pending => __('Approve and activate'),
            $this === self::Active => __('Reactivate'),
            $this === self::Suspended => __('Suspend'),
            $this === self::Archived => __('Archive'),
            default => $this->label(),
        };
    }
}
