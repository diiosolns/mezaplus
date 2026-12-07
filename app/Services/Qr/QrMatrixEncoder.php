<?php

namespace App\Services\Qr;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Encodes a URL as a QR module matrix with chillerlan/php-qrcode (ADR-0017 §1). Error
 * correction is Q (25%) without a logo and H (30%) with one; the logo space is cleared in
 * the centre and is at most 22% of the width (about 5% of the area). The quiet zone is
 * added by the renderers, never removed.
 */
final class QrMatrixEncoder
{
    public const QUIET_ZONE = 4;

    public const LOGO_RATIO = 0.22;

    /**
     * @return array{modules: list<list<bool>>, size: int, logo: ?array{start: int, width: int}}
     */
    public function encode(string $data, bool $withLogo): array
    {
        $options = new QROptions([
            'eccLevel' => $withLogo ? EccLevel::H : EccLevel::Q,
            'addQuietzone' => false,
        ]);

        $matrix = (new QRCode($options))->addByteSegment($data)->getQRMatrix();
        $size = $matrix->getSize();
        $logo = null;

        if ($withLogo) {
            // Odd (centred) and never above LOGO_RATIO of the symbol width.
            $width = (int) floor($size * self::LOGO_RATIO);
            $width -= $width % 2 === 0 ? 1 : 0;
            $matrix->setLogoSpace($width);
            $logo = ['start' => intdiv($size - $width, 2), 'width' => $width];
        }

        $modules = [];
        foreach ($matrix->getBooleanMatrix() as $row) {
            $modules[] = array_values(array_map(fn ($v): bool => (bool) $v, $row));
        }

        return ['modules' => $modules, 'size' => $size, 'logo' => $logo];
    }

    /**
     * Horizontal runs of dark modules: [x, y, length] per run (used by SVG and PDF).
     *
     * @param  list<list<bool>>  $modules
     * @return list<array{0: int, 1: int, 2: int}>
     */
    public static function runs(array $modules): array
    {
        $runs = [];
        foreach ($modules as $y => $row) {
            $start = null;
            foreach ($row as $x => $dark) {
                if ($dark && $start === null) {
                    $start = $x;
                } elseif (! $dark && $start !== null) {
                    $runs[] = [$start, $y, $x - $start];
                    $start = null;
                }
            }
            if ($start !== null) {
                $runs[] = [$start, $y, count($row) - $start];
            }
        }

        return $runs;
    }
}
