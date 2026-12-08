<?php

namespace App\Support\Export;

use App\Support\Pdf\PdfDocument;
use RuntimeException;

/**
 * Report tables as a landscape A4 PDF on the Phase 07 PDF writer (ADR-0021 §7): a title, a
 * subtitle (period and scope), then the table with the header repeated on every page. Cells
 * are cut to their column width; numbers are right-aligned.
 */
final class PdfTableWriter implements TableWriter
{
    private const PAGE = [841.89, 595.28];

    private const MARGIN = 36.0;

    private const ROW = 16.0;

    private ?PdfDocument $pdf = null;

    private string $path = '';

    private string $title = '';

    /** @var list<string> */
    private array $headings = [];

    private float $y = 0;

    private int $rows = 0;

    public function __construct(private readonly string $subtitle = '', private readonly int $maxRows = 5000) {}

    public function open(string $path, string $title, array $headings): void
    {
        $this->path = $path;
        $this->title = $title;
        $this->headings = $headings;
        $this->pdf = (new PdfDocument)->setTitle($title);
        $this->page(true);
    }

    public function row(array $row): void
    {
        if ($this->pdf === null) {
            throw new RuntimeException('The PDF is not open.');
        }
        if (++$this->rows > $this->maxRows) {
            throw new RuntimeException('Too many rows for a PDF; export CSV or Excel instead.');
        }
        if ($this->y + self::ROW > self::PAGE[1] - self::MARGIN) {
            $this->page(false);
        }
        if ($this->rows % 2 === 0) {
            $this->pdf->rect(self::MARGIN, $this->y - 11.5, self::PAGE[0] - 2 * self::MARGIN, self::ROW, [245, 246, 248]);
        }
        $this->cells(array_values($row), false);
        $this->y += self::ROW;
    }

    public function close(): void
    {
        if ($this->pdf === null) {
            return;
        }
        if (file_put_contents($this->path, $this->pdf->output()) === false) {
            throw new RuntimeException('Cannot write the PDF.');
        }
        $this->pdf = null;
    }

    private function page(bool $first): void
    {
        $this->pdf->addPage(self::PAGE);
        $this->y = self::MARGIN + 14;
        if ($first) {
            $this->pdf->text($this->title, self::MARGIN, $this->y, 15, true, self::PAGE[0] - 2 * self::MARGIN);
            $this->y += 16;
            if ($this->subtitle !== '') {
                $this->pdf->text($this->subtitle, self::MARGIN, $this->y, 9, false, self::PAGE[0] - 2 * self::MARGIN, [90, 90, 90]);
                $this->y += 18;
            }
        }
        $this->pdf->rect(self::MARGIN, $this->y - 11.5, self::PAGE[0] - 2 * self::MARGIN, self::ROW, [226, 232, 240]);
        $this->cells($this->headings, true);
        $this->y += self::ROW;
    }

    /** @param list<string|int|float|null> $cells */
    private function cells(array $cells, bool $header): void
    {
        $count = max(1, count($this->headings));
        $width = (self::PAGE[0] - 2 * self::MARGIN) / $count;
        foreach ($cells as $i => $value) {
            $text = (string) ($value ?? '');
            $numeric = ! $header && preg_match('/^-?[\d,]+(\.\d+)?%?$/', $text) === 1;
            $this->pdf->text($text, self::MARGIN + $i * $width + 3, $this->y, 8.5, $header, $width - 6, [20, 20, 20], $numeric);
        }
    }
}
