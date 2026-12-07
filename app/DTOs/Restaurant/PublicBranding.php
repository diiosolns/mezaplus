<?php

namespace App\DTOs\Restaurant;

/**
 * What the public menu (Phase 07) may show about a restaurant's brand. Values are already
 * validated and resolved for the restaurant's plan: without advanced branding the
 * secondary colour, layout and font fall back to the defaults (saved values are kept).
 * Images are media public ids; Phase 07 turns them into public URLs.
 */
final readonly class PublicBranding
{
    /**
     * @param  array{public_id: string, width: int, height: int, alt: ?string}|null  $logo
     * @param  array{public_id: string, width: int, height: int, alt: ?string}|null  $cover
     * @param  list<array{platform: string, label: string, url: string}>  $socialLinks
     */
    public function __construct(
        public string $displayName,
        public ?string $description,
        public ?array $logo,
        public ?array $cover,
        public string $primaryColor,
        public string $onPrimaryColor,
        public string $secondaryColor,
        public string $theme,
        public string $layout,
        public string $font,
        public string $fontStack,
        public ?string $phone,
        public ?string $email,
        public ?string $website,
        public array $socialLinks,
        public bool $advanced,
    ) {}

    /** CSS custom properties for a style attribute; every value is allowlisted. */
    public function cssVariables(): string
    {
        return sprintf(
            '--brand-primary: %s; --brand-on-primary: %s; --brand-secondary: %s; --brand-font: %s;',
            $this->primaryColor, $this->onPrimaryColor, $this->secondaryColor, $this->fontStack,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
