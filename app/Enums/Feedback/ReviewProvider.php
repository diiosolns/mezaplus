<?php

namespace App\Enums\Feedback;

/** review_links.provider (ADR-0021 §11): independent review sites, never tied to a rating or reward. */
enum ReviewProvider: string
{
    case Google = 'google';
    case Tripadvisor = 'tripadvisor';
    case Facebook = 'facebook';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Tripadvisor => 'Tripadvisor',
            self::Facebook => 'Facebook',
            self::Other => __('Other review site'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Google => 'ti-brand-google',
            self::Tripadvisor => 'ti-star',
            self::Facebook => 'ti-brand-facebook',
            self::Other => 'ti-external-link',
        };
    }
}
