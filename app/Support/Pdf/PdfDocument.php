<?php

namespace App\Support\Pdf;

use InvalidArgumentException;

/**
 * Minimal PDF 1.4 writer for printable QR codes (ADR-0017 §2): filled rectangles (the QR
 * modules stay vector, so print is sharp at any size), dashed cut lines, JPEG images and
 * single-line text in the standard Helvetica fonts (WinAnsiEncoding, no embedded fonts).
 * Coordinates are in points from the top-left corner of the page; content streams are
 * Flate-compressed. Nothing user-supplied is interpreted: text is converted to
 * Windows-1252 and escaped, colours are numbers.
 */
final class PdfDocument
{
    public const A4 = [595.28, 841.89];

    public const A5 = [419.53, 595.28];

    public const A6 = [297.64, 419.53];

    /** @var list<array{w: float, h: float, ops: list<string>}> */
    private array $pages = [];

    /** @var array<string, array{bytes: string, w: int, h: int}> */
    private array $images = [];

    private string $title = '';

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /** @param  array{0: float, 1: float}  $size */
    public function addPage(array $size = self::A4): self
    {
        $this->pages[] = ['w' => $size[0], 'h' => $size[1], 'ops' => []];

        return $this;
    }

    /** @param  array{0: int, 1: int, 2: int}  $rgb  0–255 */
    public function rect(float $x, float $y, float $w, float $h, array $rgb): self
    {
        $page = $this->current();

        return $this->op(sprintf('%s rg %s %s %s %s re f', $this->rgb($rgb), $this->n($x), $this->n($page['h'] - $y - $h), $this->n($w), $this->n($h)));
    }

    /**
     * Many cells of one colour in one fill (QR modules). Each cell is [x, y, w, h].
     *
     * @param  list<array{0: float, 1: float, 2: float, 3: float}>  $cells
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    public function cells(array $cells, array $rgb): self
    {
        $h = $this->current()['h'];
        $parts = [$this->rgb($rgb).' rg'];
        foreach ($cells as [$x, $y, $cw, $ch]) {
            $parts[] = sprintf('%s %s %s %s re', $this->n($x), $this->n($h - $y - $ch), $this->n($cw), $this->n($ch));
        }
        $parts[] = 'f';

        return $this->op(implode("\n", $parts));
    }

    /** @param  array{0: int, 1: int, 2: int}  $rgb */
    public function dashedRect(float $x, float $y, float $w, float $h, array $rgb): self
    {
        $page = $this->current();

        return $this->op(sprintf('q %s RG 0.5 w [3 3] 0 d %s %s %s %s re S Q', $this->rgb($rgb), $this->n($x), $this->n($page['h'] - $y - $h), $this->n($w), $this->n($h)));
    }

    /** Registers a JPEG once; returns its resource name. */
    public function addJpeg(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info[2] ?? null) !== IMAGETYPE_JPEG) {
            throw new InvalidArgumentException('Only JPEG images can be embedded.');
        }

        $name = 'Im'.(count($this->images) + 1);
        $this->images[$name] = ['bytes' => $bytes, 'w' => (int) $info[0], 'h' => (int) $info[1]];

        return $name;
    }

    public function image(string $name, float $x, float $y, float $w, float $h): self
    {
        if (! isset($this->images[$name])) {
            throw new InvalidArgumentException('Unknown image.');
        }
        $page = $this->current();

        return $this->op(sprintf('q %s 0 0 %s %s %s cm /%s Do Q', $this->n($w), $this->n($h), $this->n($x), $this->n($page['h'] - $y - $h), $name));
    }

    /**
     * One line of text centred on $centerX with its baseline at $baselineY; the size shrinks
     * (down to 6 pt) until the line fits $maxWidth.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    public function centeredText(string $text, float $centerX, float $baselineY, float $size, bool $bold, float $maxWidth, array $rgb = [0, 0, 0]): self
    {
        $encoded = self::winAnsi($text);
        if ($encoded === '') {
            return $this;
        }

        while ($size > 6 && self::textWidth($encoded, $size, $bold) > $maxWidth) {
            $size -= 0.5;
        }
        $width = self::textWidth($encoded, $size, $bold);
        $page = $this->current();

        return $this->op(sprintf('BT /%s %s Tf %s rg %s %s Td (%s) Tj ET',
            $bold ? 'F2' : 'F1', $this->n($size), $this->rgb($rgb),
            $this->n($centerX - $width / 2), $this->n($page['h'] - $baselineY), self::escape($encoded)));
    }

    /**
     * One line of left-aligned text with its baseline at $baselineY, cut with "..." to fit
     * $maxWidth (report tables, ADR-0021 §7).
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    public function text(string $text, float $x, float $baselineY, float $size, bool $bold, float $maxWidth, array $rgb = [0, 0, 0], bool $alignRight = false): self
    {
        $encoded = self::winAnsi($text);
        if ($encoded === '') {
            return $this;
        }
        if (self::textWidth($encoded, $size, $bold) > $maxWidth) {
            while ($encoded !== '' && self::textWidth($encoded.'...', $size, $bold) > $maxWidth) {
                $encoded = substr($encoded, 0, -1);
            }
            $encoded .= '...';
        }
        $page = $this->current();
        $left = $alignRight ? $x + $maxWidth - self::textWidth($encoded, $size, $bold) : $x;

        return $this->op(sprintf('BT /%s %s Tf %s rg %s %s Td (%s) Tj ET',
            $bold ? 'F2' : 'F1', $this->n($size), $this->rgb($rgb),
            $this->n($left), $this->n($page['h'] - $baselineY), self::escape($encoded)));
    }

    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $next = 5;

        $xobjects = [];
        foreach ($this->images as $name => $image) {
            $objects[$next] = sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $image['w'], $image['h'], strlen($image['bytes']), $image['bytes']);
            $xobjects[] = '/'.$name.' '.$next.' 0 R';
            $next++;
        }
        $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>'.($xobjects !== [] ? ' /XObject << '.implode(' ', $xobjects).' >>' : '').' >>';

        $kids = [];
        foreach ($this->pages as $page) {
            $stream = (string) gzcompress(implode("\n", $page['ops']), 9);
            $objects[$next] = sprintf("<< /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream", strlen($stream), $stream);
            $objects[$next + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>',
                $this->n($page['w']), $this->n($page['h']), $resources, $next);
            $kids[] = ($next + 1).' 0 R';
            $next += 2;
        }
        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kids), count($kids));
        $objects[$next] = sprintf('<< /Title (%s) /Producer (MezaPlus) >>', self::escape(self::winAnsi($this->title)));
        $info = $next;
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.sprintf("trailer\n<< /Size %d /Root 1 0 R /Info %d 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objects) + 1, $info, $xref);
    }

    /** UTF-8 → Windows-1252 (characters outside it are transliterated or dropped). */
    public static function winAnsi(string $text): string
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '');
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }

    public static function textWidth(string $winAnsi, float $size, bool $bold): float
    {
        $widths = $bold ? HelveticaMetrics::BOLD : HelveticaMetrics::REGULAR;
        $total = 0;
        foreach (str_split($winAnsi) as $char) {
            $total += $widths[ord($char)] ?? 556;
        }

        return $total * $size / 1000;
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r', "\n" => '\\n']);
    }

    /** @return array{w: float, h: float, ops: list<string>} */
    private function current(): array
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        return $this->pages[array_key_last($this->pages)];
    }

    private function op(string $op): self
    {
        $this->current();
        $this->pages[array_key_last($this->pages)]['ops'][] = $op;

        return $this;
    }

    /** @param  array{0: int, 1: int, 2: int}  $rgb */
    private function rgb(array $rgb): string
    {
        return implode(' ', array_map(fn (int $c): string => $this->n(max(0, min(255, $c)) / 255), $rgb));
    }

    private function n(float $value): string
    {
        $formatted = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
    }
}
