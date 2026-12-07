<?php

namespace App\Reports\Export;

use RuntimeException;
use ZipArchive;

/**
 * The legacy xlsx_helper.php workbook (same parts, styles, column widths and
 * cell types, B9 V6), written to temporary files instead of memory (B9 §6.5):
 * the sheet rows are streamed to a file while the column widths are measured,
 * the sheet is assembled from files and zipped with ZipArchive (ext-zip).
 * The caller sends the returned file and deletes it.
 */
final class XlsxWriter
{
    /** @param iterable<array{0: list<array{v: mixed, t: string}>, 1: string}> $lines */
    public static function build(iterable $lines, string $sheetName): string
    {
        $rowsFile = self::tempFile();
        $sheetFile = self::tempFile();
        $zipFile = self::tempFile();
        try {
            $widths = self::writeRows($lines, $rowsFile);
            self::writeSheet($rowsFile, $sheetFile, $widths);

            $zip = new ZipArchive;
            if ($zip->open($zipFile, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The Excel file could not be created.');
            }
            foreach (self::parts($sheetName) as $name => $xml) {
                $zip->addFromString($name, $xml);
            }
            $zip->addFile($sheetFile, 'xl/worksheets/sheet1.xml');
            $zip->close();
        } catch (\Throwable $e) {
            @unlink($zipFile);
            throw $e;
        } finally {
            @unlink($rowsFile);
            @unlink($sheetFile);
        }

        return $zipFile;
    }

    /** Legacy xlsx_column_name(): A, B, … Z, AA, AB … */
    public static function columnName(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $m = ($index - 1) % 26;
            $name = chr(65 + $m).$name;
            $index = intdiv($index - $m - 1, 26);
        }

        return $name;
    }

    /** Legacy xlsx_escape(). */
    public static function escape(mixed $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @return array<int, int> column index => width */
    private static function writeRows(iterable $lines, string $file): array
    {
        // style numbers: 0 normal, 1 bold, 2 header, 3 number, 4 number bold, 5 percent, 6 title
        $styleOfText = ['bold' => 1, 'header' => 2, 'title' => 6];
        $widths = [];
        $out = fopen($file, 'wb');
        $rowIndex = 0;
        foreach ($lines as [$cells, $style]) {
            $rowIndex++;
            $xml = '';
            foreach ($cells as $colIndex => $cell) {
                $value = $cell['v'] ?? '';
                $type = $cell['t'] ?? 'text';
                $ref = self::columnName($colIndex).$rowIndex;
                if ($style !== 'title') {
                    $widths[$colIndex] = max($widths[$colIndex] ?? 8, min(mb_strlen((string) $value) + 2, 50));
                }
                if (in_array($type, ['int', 'money', 'pct'], true) && $value !== '' && $value !== null && is_numeric($value)) {
                    $s = $type === 'pct' ? 5 : ($style === 'bold' ? 4 : 3);
                    $xml .= '<c r="'.$ref.'" s="'.$s.'"><v>'.(0 + $value).'</v></c>';
                } else {
                    $s = $styleOfText[$style] ?? 0;
                    $xml .= '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($value).'</t></is></c>';
                }
            }
            fwrite($out, '<row r="'.$rowIndex.'">'.$xml.'</row>');
        }
        fclose($out);

        return $widths;
    }

    /** @param array<int, int> $widths */
    private static function writeSheet(string $rowsFile, string $sheetFile, array $widths): void
    {
        $cols = '';
        foreach ($widths as $colIndex => $w) {
            $cols .= '<col min="'.($colIndex + 1).'" max="'.($colIndex + 1).'" width="'.$w.'" customWidth="1"/>';
        }
        $out = fopen($sheetFile, 'wb');
        fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($cols !== '' ? '<cols>'.$cols.'</cols>' : '').'<sheetData>');
        $in = fopen($rowsFile, 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fwrite($out, '</sheetData></worksheet>');
        fclose($out);
    }

    /** @return array<string, string> the fixed parts of the legacy workbook */
    private static function parts(string $sheetName): array
    {
        $name = self::escape(mb_substr((string) preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', $sheetName), 0, 31));

        return [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="'.$name.'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<numFmts count="1"><numFmt numFmtId="164" formatCode="0.0&quot;%&quot;"/></numFmts>'
                .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font>'
                .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
                .'<font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
                .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                .'<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="7">'
                .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
                .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                .'<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
                .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                .'</cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                .'</styleSheet>',
        ];
    }

    private static function tempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'b9x');
        if ($file === false) {
            throw new RuntimeException('The Excel file could not be created.');
        }

        return $file;
    }
}
