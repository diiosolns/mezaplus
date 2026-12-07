<?php

namespace App\Services\Qr;

use App\Enums\Qr\QrCodeType;
use App\Models\Media\MediaAsset;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Tenant;
use App\Services\Restaurant\RestaurantProfileService;
use App\Support\Pdf\PdfDocument;
use App\Support\TenantContext;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * SRS §04/§10 QRCodeExportService (ADR-0017 §14): PNG (512/1024/2048 px, code only), SVG and
 * printable PDF cards (A6/A5) with the restaurant name, label and a bilingual caption, plus
 * an A4 sheet of a branch's table codes (6 per page) for printing.
 *
 * Every export draws the same matrix: dark modules on white, quiet zone of 4 modules, the
 * restaurant logo in the cleared centre when enabled (error correction H). The printed URL
 * is the permanent /q/{token} address, so menu changes never need a reprint.
 */
class QRCodeExportService
{
    public const PNG_SIZES = [512, 1024, 2048];

    public const PAPERS = ['a6' => PdfDocument::A6, 'a5' => PdfDocument::A5];

    public const SHEET_PER_PAGE = 6;

    public const CAPTION_EN = 'Scan for the menu';

    public const CAPTION_SW = 'Changanua kuona menyu';

    private ?GdImage $logoImage = null;

    private bool $logoLoaded = false;

    public function __construct(
        private readonly TenantContext $context,
        private readonly QrMatrixEncoder $encoder,
        private readonly RestaurantProfileService $profiles,
    ) {}

    public function png(QrCode $code, int $size = 1024): string
    {
        if (! in_array($size, self::PNG_SIZES, true)) {
            throw new InvalidArgumentException('Unsupported PNG size.');
        }

        $design = QrDesign::fromStored($code->design_settings);
        $logo = $design->logo ? $this->logo() : null;
        $qr = $this->encoder->encode($code->url(), $logo !== null);
        $count = $qr['size'] + 2 * QrMatrixEncoder::QUIET_ZONE;
        $module = max(1, intdiv($size, $count));
        $offset = intdiv($size - $module * $count, 2) + QrMatrixEncoder::QUIET_ZONE * $module;

        $image = imagecreatetruecolor($size, $size);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        [$r, $g, $b] = self::rgb($design->foreground);
        $dark = (int) imagecolorallocate($image, $r, $g, $b);

        foreach (QrMatrixEncoder::runs($qr['modules']) as [$x, $y, $length]) {
            imagefilledrectangle($image, $offset + $x * $module, $offset + $y * $module,
                $offset + ($x + $length) * $module - 1, $offset + ($y + 1) * $module - 1, $dark);
        }

        if ($logo !== null && $qr['logo'] !== null) {
            $box = $this->logoBox($qr['logo'], $module, $offset);
            $this->placeLogo($image, $logo, ...$box);
        }

        ob_start();
        imagepng($image, null, 9);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    public function svg(QrCode $code): string
    {
        $design = QrDesign::fromStored($code->design_settings);
        $logo = $design->logo ? $this->logo() : null;
        $qr = $this->encoder->encode($code->url(), $logo !== null);
        $quiet = QrMatrixEncoder::QUIET_ZONE;
        $width = $qr['size'] + 2 * $quiet;
        $lines = $this->textLines($code, $design);
        $scale = $width / 250;
        $height = $width + ($lines === [] ? 0 : 1 + array_sum(array_map(fn (array $l): float => $l[1] * $scale * 1.35, $lines)));

        $path = '';
        foreach (QrMatrixEncoder::runs($qr['modules']) as [$x, $y, $length]) {
            $path .= 'M'.($x + $quiet).' '.($y + $quiet).'h'.$length.'v1h-'.$length.'z';
        }

        $svg = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %s" width="%d" height="%s" role="img" aria-label="%s">',
                $width, self::num($height), $width * 10, self::num($height * 10), self::xml(__('QR code').': '.$code->name))
            .sprintf('<rect width="100%%" height="100%%" fill="#ffffff"/><path fill="%s" shape-rendering="crispEdges" d="%s"/>', $design->foreground, $path);

        if ($logo !== null && $qr['logo'] !== null) {
            [$x, $y, $w, $h] = $this->logoBox($qr['logo'], 1, $quiet, fractional: true);
            $svg .= sprintf('<image x="%s" y="%s" width="%s" height="%s" preserveAspectRatio="xMidYMid meet" href="data:image/png;base64,%s"/>',
                self::num($x), self::num($y), self::num($w), self::num($h), base64_encode($this->logoPng($logo)));
        }

        $baseline = $width;
        foreach ($lines as [$text, $size, $bold]) {
            $baseline += $size * $scale * 1.35;
            $svg .= sprintf('<text x="%s" y="%s" text-anchor="middle" font-family="Helvetica, Arial, sans-serif" font-size="%s"%s fill="#000000" textLength="%s" lengthAdjust="spacingAndGlyphs">%s</text>',
                self::num($width / 2), self::num($baseline), self::num($size * $scale), $bold ? ' font-weight="bold"' : '',
                self::num(min($width - 2, PdfDocument::textWidth(PdfDocument::winAnsi($text), $size * $scale, $bold))), self::xml($text));
        }

        return $svg.'</svg>'."\n";
    }

    public function pdf(QrCode $code, string $paper = 'a6'): string
    {
        $size = self::PAPERS[$paper] ?? throw new InvalidArgumentException('Unsupported paper size.');
        $pdf = (new PdfDocument)->setTitle($code->name)->addPage($size);
        $margin = $size[0] * 0.09;
        $this->drawCard($pdf, $code, $margin, $margin, $size[0] - 2 * $margin, $size[1] - 2 * $margin);

        return $pdf->output();
    }

    /**
     * A4 sheets with 6 codes per page and cut lines (decision: bulk print of a branch's tables).
     *
     * @param  iterable<QrCode>  $codes
     */
    public function sheet(iterable $codes, string $title): string
    {
        $pdf = (new PdfDocument)->setTitle($title);
        [$pageW, $pageH] = PdfDocument::A4;
        $cellW = $pageW / 2;
        $cellH = $pageH / 3;
        $index = 0;

        foreach ($codes as $code) {
            if ($index % self::SHEET_PER_PAGE === 0) {
                $pdf->addPage(PdfDocument::A4);
            }
            $col = $index % 2;
            $row = intdiv($index % self::SHEET_PER_PAGE, 2);
            $x = $col * $cellW;
            $y = $row * $cellH;
            $pdf->dashedRect($x, $y, $cellW, $cellH, [190, 190, 190]);
            $this->drawCard($pdf, $code, $x + 24, $y + 16, $cellW - 48, $cellH - 28);
            $index++;
        }

        if ($index === 0) {
            $pdf->addPage(PdfDocument::A4);
        }

        return $pdf->output();
    }

    public function filename(QrCode $code, string $extension): string
    {
        $slug = Str::slug($code->name) ?: 'qr-code';

        return 'qr-'.mb_substr($slug, 0, 60).'.'.$extension;
    }

    /** Code at the top of the box, text lines under it, all centred. */
    private function drawCard(PdfDocument $pdf, QrCode $code, float $x, float $y, float $width, float $height): void
    {
        $design = QrDesign::fromStored($code->design_settings);
        $logo = $design->logo ? $this->logo() : null;
        $qr = $this->encoder->encode($code->url(), $logo !== null);
        $lines = $this->textLines($code, $design);
        $textHeight = $lines === [] ? 0 : 8 + array_sum(array_map(fn (array $l): float => $l[1] * $width / 250 * 1.35, $lines));
        $side = min($width, $height - $textHeight);
        $count = $qr['size'] + 2 * QrMatrixEncoder::QUIET_ZONE;
        $module = $side / $count;
        $left = $x + ($width - $side) / 2;
        $origin = QrMatrixEncoder::QUIET_ZONE * $module;

        $cells = [];
        foreach (QrMatrixEncoder::runs($qr['modules']) as [$mx, $my, $length]) {
            // A hair of overlap avoids hairline gaps between runs in some viewers.
            $cells[] = [$left + $origin + $mx * $module, $y + $origin + $my * $module, $length * $module, $module + 0.05];
        }
        $pdf->cells($cells, self::rgb($design->foreground));

        if ($logo !== null && $qr['logo'] !== null) {
            [$lx, $ly, $lw, $lh] = $this->logoBox($qr['logo'], $module, 0, fractional: true);
            $pdf->image($pdf->addJpeg($this->logoJpeg($logo)), $left + $origin + $lx, $y + $origin + $ly, $lw, $lh);
        }

        $baseline = $y + $side + 4;
        foreach ($lines as [$text, $size, $bold]) {
            $pt = $size * $width / 250;
            $baseline += $pt * 1.35;
            $pdf->centeredText($text, $x + $width / 2, $baseline, $pt, $bold, $width);
        }
    }

    /**
     * Restaurant name, the label (custom, or the table/branch) and the bilingual caption.
     *
     * @return list<array{0: string, 1: float, 2: bool}> text, size (per 250 units), bold
     */
    private function textLines(QrCode $code, QrDesign $design): array
    {
        $tenant = $this->tenant();
        $locale = $tenant->locale;
        $label = $design->label ?? match ($code->type) {
            QrCodeType::Table => __('Table :number', ['number' => $code->table?->table_number], $locale),
            QrCodeType::Branch => $code->branch?->name,
            default => null,
        };

        $lines = [[$this->profiles->profile()->display_name, 15.0, true]];
        if ($label !== null && $label !== '') {
            $lines[] = [$label, 14.0, true];
        }
        if ($design->caption) {
            $lines[] = [self::CAPTION_EN, 10.0, false];
            $lines[] = [self::CAPTION_SW, 10.0, false];
        }

        return $lines;
    }

    /**
     * Logo rectangle inside the cleared space with half a module of white around it, keeping
     * the logo's aspect ratio. Returns [x, y, w, h] in pixels (or units when fractional).
     *
     * @param  array{start: int, width: int}  $space
     * @return array{0: float|int, 1: float|int, 2: float|int, 3: float|int}
     */
    private function logoBox(array $space, float|int $module, float|int $offset, bool $fractional = false): array
    {
        $logo = $this->logo();
        $box = ($space['width'] - 1) * $module;
        $ratio = $logo !== null ? imagesx($logo) / max(1, imagesy($logo)) : 1;
        [$w, $h] = $ratio >= 1 ? [$box, $box / $ratio] : [$box * $ratio, $box];
        $x = $offset + $space['start'] * $module + ($space['width'] * $module - $w) / 2;
        $y = $offset + $space['start'] * $module + ($space['width'] * $module - $h) / 2;

        return $fractional ? [$x, $y, $w, $h] : [(int) round($x), (int) round($y), (int) round($w), (int) round($h)];
    }

    private function placeLogo(GdImage $target, GdImage $logo, int $x, int $y, int $w, int $h): void
    {
        imagecopyresampled($target, $logo, $x, $y, 0, 0, max(1, $w), max(1, $h), imagesx($logo), imagesy($logo));
    }

    /** The restaurant logo flattened on white, or null (no logo, unreadable file). */
    private function logo(): ?GdImage
    {
        if ($this->logoLoaded) {
            return $this->logoImage;
        }
        $this->logoLoaded = true;

        $id = $this->profiles->profile()->logo_media_id;
        $asset = $id !== null ? MediaAsset::query()->find($id) : null;
        if ($asset === null) {
            return null;
        }

        try {
            $source = @imagecreatefromstring((string) Storage::disk($asset->disk)->get($asset->path));
        } catch (Throwable) {
            $source = false;
        }
        if ($source === false) {
            return null;
        }

        $flat = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));
        imagedestroy($source);

        return $this->logoImage = $flat;
    }

    private function logoPng(GdImage $logo): string
    {
        ob_start();
        imagepng($logo, null, 9);

        return (string) ob_get_clean();
    }

    private function logoJpeg(GdImage $logo): string
    {
        ob_start();
        imagejpeg($logo, null, 90);

        return (string) ob_get_clean();
    }

    private function tenant(): Tenant
    {
        return $this->context->tenantOrFail('export QR code');
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }

    private static function num(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
