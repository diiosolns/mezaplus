<?php

namespace App\Support\Export;

/**
 * Writes a report table to a file (ADR-0021 §7): one header row, then data rows. Values are
 * plain strings or numbers; writers never evaluate them.
 */
interface TableWriter
{
    /** @param list<string> $headings */
    public function open(string $path, string $title, array $headings): void;

    /**
     * Cells in column order; keys are ignored.
     *
     * @param  array<array-key, string|int|float|null>  $row
     */
    public function row(array $row): void;

    public function close(): void;
}
