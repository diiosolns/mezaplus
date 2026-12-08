<?php

namespace App\Support\Export;

use RuntimeException;

/**
 * RFC 4180 CSV with a UTF-8 byte order mark (so spreadsheet programs read Swahili text
 * correctly) and formula-injection protection (ADR-0021 §7, OWASP "CSV injection"): a text
 * cell that starts with = + - @, a tab or a carriage return is prefixed with an apostrophe,
 * so a spreadsheet shows it as text instead of running it. Plain numbers are left as they are
 * (a negative number such as -5, -1200.50 or -1,200 is not a formula).
 */
final class CsvWriter implements TableWriter
{
    /** @var resource|null */
    private $handle = null;

    public function open(string $path, string $title, array $headings): void
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open the export file.');
        }
        $this->handle = $handle;
        fwrite($handle, "\xEF\xBB\xBF");
        $this->row($headings);
    }

    public function row(array $row): void
    {
        if ($this->handle === null) {
            throw new RuntimeException('The CSV file is not open.');
        }
        fwrite($this->handle, implode(',', array_map(fn ($v): string => self::quote(self::cell($v)), $row))."\r\n");
    }

    public function close(): void
    {
        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /** Neutralises a value a spreadsheet would treat as a formula. */
    public static function cell(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (preg_match('/^-?(\d+|\d{1,3}(,\d{3})+)(\.\d+)?$/', $value) === 1) {
            return $value;
        }
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private static function quote(string $value): string
    {
        if (strpbrk($value, ",\"\r\n") === false && ! str_starts_with($value, "'") && $value === trim($value)) {
            return $value;
        }

        return '"'.str_replace('"', '""', $value).'"';
    }
}
