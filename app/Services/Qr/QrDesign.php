<?php

namespace App\Services\Qr;

use App\Exceptions\Qr\QrRuleViolation;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Services\Restaurant\BrandingService;

/**
 * qr_codes.design_settings (ADR-0017 §14). Codes are always dark modules on a white
 * background with a quiet zone of at least 4 modules; the colour must reach a 4.5:1
 * contrast with white so phone cameras read it reliably. Labels are plain text.
 */
final readonly class QrDesign
{
    public const MIN_CONTRAST = 4.5;

    public const LABEL_MAX = 40;

    public function __construct(
        public string $foreground = '#000000',
        public bool $logo = true,
        public ?string $label = null,
        public bool $caption = true,
    ) {}

    /** @param  array<string, mixed>|null  $input */
    public static function fromInput(?array $input): self
    {
        $input ??= [];

        try {
            $foreground = BrandingService::color((string) ($input['foreground'] ?? '#000000'), 'design.foreground');
        } catch (RestaurantRuleViolation $e) {
            throw new QrRuleViolation($e->getMessage(), 'design.foreground');
        }

        if (BrandingService::contrast($foreground, '#ffffff') < self::MIN_CONTRAST) {
            throw new QrRuleViolation(__('Choose a darker colour: QR codes need strong contrast with the white background.'), 'design.foreground');
        }

        $label = isset($input['label']) ? trim(preg_replace('/\s+/u', ' ', (string) $input['label']) ?? '') : '';
        if (mb_strlen($label) > self::LABEL_MAX) {
            throw new QrRuleViolation(__('The label may have at most :max characters.', ['max' => self::LABEL_MAX]), 'design.label');
        }

        return new self(
            foreground: $foreground,
            logo: filter_var($input['logo'] ?? true, FILTER_VALIDATE_BOOL),
            label: $label === '' ? null : $label,
            caption: filter_var($input['caption'] ?? true, FILTER_VALIDATE_BOOL),
        );
    }

    /** @param  array<string, mixed>|null  $stored */
    public static function fromStored(?array $stored): self
    {
        try {
            return self::fromInput($stored);
        } catch (QrRuleViolation) {
            return new self;
        }
    }

    /** @return array{foreground: string, logo: bool, label: ?string, caption: bool} */
    public function toArray(): array
    {
        return ['foreground' => $this->foreground, 'logo' => $this->logo, 'label' => $this->label, 'caption' => $this->caption];
    }
}
