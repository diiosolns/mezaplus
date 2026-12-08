<?php

namespace App\Support\Export;

use RuntimeException;
use ZipArchive;

/**
 * Minimal Office Open XML spreadsheet (one sheet, inline strings, bold header row) written
 * with ZipArchive, no extra package (ADR-0021 §7). Rows are streamed to a temporary file and
 * zipped on close, so large exports do not sit in memory. Numbers become numeric cells; text
 * is always an inline string (never a formula), XML-escaped, with control characters removed.
 * Text cells that start with = + - @ get the same apostrophe as the CSV export so the value
 * stays inert when copied into another program.
 */
final class XlsxWriter implements TableWriter
{
    private string $path = '';

    private string $title = '';

    private string $sheetTemp = '';

    /** @var resource|null */
    private $sheet = null;

    private int $rowNumber = 0;

    private int $columns = 0;

    public function open(string $path, string $title, array $headings): void
    {
        $this->path = $path;
        $this->title = $title;
        $this->columns = count($headings);
        $this->sheetTemp = (string) tempnam(sys_get_temp_dir(), 'mzx');
        $handle = fopen($this->sheetTemp, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open the export file.');
        }
        $this->sheet = $handle;
        fwrite($handle, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>');
        $this->write($headings, true);
    }

    public function row(array $row): void
    {
        $this->write($row, false);
    }

    public function close(): void
    {
        if ($this->sheet === null) {
            return;
        }
        fwrite($this->sheet, '</sheetData></worksheet>');
        fclose($this->sheet);
        $this->sheet = null;

        $zip = new ZipArchive;
        if ($zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($this->sheetTemp);
            throw new RuntimeException('Cannot create the spreadsheet.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::escape(self::sheetName($this->title)).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'</styleSheet>');
        $zip->addFile($this->sheetTemp, 'xl/worksheets/sheet1.xml');
        $ok = $zip->close();
        @unlink($this->sheetTemp);
        if (! $ok) {
            throw new RuntimeException('Cannot write the spreadsheet.');
        }
    }

    /** @param list<string|int|float|null> $values */
    private function write(array $values, bool $header): void
    {
        if ($this->sheet === null) {
            throw new RuntimeException('The spreadsheet is not open.');
        }
        $this->rowNumber++;
        $cells = '';
        foreach (array_values($values) as $i => $value) {
            $ref = self::column($i).$this->rowNumber;
            $style = $header ? ' s="1"' : '';
            if (! $header && (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?\d{1,15}(\.\d+)?$/', $value) === 1))) {
                $cells .= '<c r="'.$ref.'"'.$style.'><v>'.$value.'</v></c>';
            } elseif ($value !== null && $value !== '') {
                $cells .= '<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.self::escape(CsvWriter::cell((string) $value)).'</t></is></c>';
            }
        }
        fwrite($this->sheet, '<row r="'.$this->rowNumber.'">'.$cells.'</row>');
    }

    public static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    private static function escape(string $value): string
    {
        $value = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $value);

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sheetName(string $title): string
    {
        $name = trim((string) preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title));

        return mb_substr($name === '' ? 'Report' : $name, 0, 31);
    }
}
