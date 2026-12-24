<?php

namespace App\Workbook;

use RuntimeException;
use ZipArchive;

/**
 * Neue Excel-Datei mit mehreren Blättern und echten Zahlen (Auswertungen). EduKSX-Core schreibt in Tabellen nur Texte;
 * damit in Excel gerechnet werden kann, braucht es hier Zahlenzellen. Texte sind immer Texte, nie Formeln.
 */
final class PlainXlsx
{
    private const TEXT = 0;

    private const HEAD = 1;

    private const AMOUNT = 2;

    private const BOLD = 1;

    private const BOLD_AMOUNT = 3;

    private const PERCENT = 4;

    /** @var list<array{name: string, header: list<string>, rows: list<array{cells: list<string|int|float|XlsxValue|null>, bold: bool}>, above: list<list<string>>}> */
    private array $sheets = [];

    /**
     * @param  list<string>  $header
     * @param  list<array{cells: list<string|int|float|XlsxValue|null>, bold: bool}>  $rows  Zahlen als int/float (Format 1'234.50)
     * @param  list<list<string>>  $above  Zeilen über der Kopfzeile, z. B. Titel
     */
    public function sheet(string $name, array $header, array $rows, array $above = []): self
    {
        $clean = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));
        $this->sheets[] = ['name' => mb_substr($clean === '' ? 'Tabelle' : $clean, 0, 31), 'header' => $header, 'rows' => $rows, 'above' => $above];

        return $this;
    }

    public function build(): string
    {
        if ($this->sheets === []) {
            throw new RuntimeException('Eine Excel-Datei braucht mindestens ein Blatt.');
        }
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Die Excel-Datei konnte nicht erstellt werden.');
        }
        try {
            $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
            $types = '';
            $list = '';
            $relations = '';
            foreach ($this->sheets as $i => $sheet) {
                $n = $i + 1;
                $types .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
                $list .= '<sheet name="'.self::xml($sheet['name'])."\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
                $relations .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
                $zip->addFromString("xl/worksheets/sheet{$n}.xml", $head.self::worksheet($sheet['header'], $sheet['rows'], $sheet['above']));
            }
            $style = count($this->sheets) + 1;
            $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
            $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', $head.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$list.'</sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relations
                ."<Relationship Id=\"rId{$style}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>");
            $zip->addFromString('xl/styles.xml', $head.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00;[Red]\-#,##0.00"/></numFmts>'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
                .'<cellXfs count="5"><xf fontId="0"/><xf fontId="1" applyFont="1"/><xf numFmtId="164" fontId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="1" applyNumberFormat="1" applyFont="1"/><xf numFmtId="10" fontId="0" applyNumberFormat="1"/></cellXfs></styleSheet>');
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  list<string>  $header
     * @param  list<array{cells: list<string|int|float|XlsxValue|null>, bold: bool}>  $rows
     * @param  list<list<string>>  $above
     */
    private static function worksheet(array $header, array $rows, array $above): string
    {
        $cols = '';
        foreach ($header as $c => $title) {
            $width = mb_strlen($title) + 3;
            foreach ($rows as $row) {
                $value = $row['cells'][$c] ?? '';
                $width = max($width, is_string($value) ? mb_strlen($value) + 2 : 14);
            }
            $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.max(10, min(90, $width)).'" customWidth="1"/>';
        }
        $data = '';
        foreach ($above as $r => $cells) {
            $data .= self::row($r + 1, $cells, self::HEAD, self::HEAD);
        }
        $top = count($above) + 1;
        $data .= self::row($top, $header, self::HEAD, self::HEAD);
        foreach ($rows as $r => $row) {
            $data .= self::row($top + $r + 1, $row['cells'], $row['bold'] ? self::BOLD : self::TEXT, $row['bold'] ? self::BOLD_AMOUNT : self::AMOUNT);
        }

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$top.'" topLeftCell="A'.($top + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols === '' ? '' : "<cols>{$cols}</cols>")."<sheetData>{$data}</sheetData>"
            .'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape"/></worksheet>';
    }

    /** @param  list<string|int|float|XlsxValue|null>  $cells */
    private static function row(int $number, array $cells, int $textStyle, int $numberStyle): string
    {
        $out = '';
        foreach ($cells as $c => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $ref = self::column($c).$number;
            if ($value instanceof XlsxValue) {
                $formula = $value->formula === null ? '' : '<f>'.self::xml($value->formula).'</f>';
                $out .= "<c r=\"{$ref}\" s=\"".($value->percent ? self::PERCENT : $numberStyle)."\">{$formula}<v>".json_encode($value->value).'</v></c>';

                continue;
            }
            $out .= is_string($value)
                ? "<c r=\"{$ref}\" t=\"inlineStr\" s=\"{$textStyle}\"><is><t xml:space=\"preserve\">".self::xml($value).'</t></is></c>'
                : "<c r=\"{$ref}\" s=\"{$numberStyle}\"><v>".json_encode($value).'</v></c>';
        }

        return "<row r=\"{$number}\">{$out}</row>";
    }

    public static function column(int $index): string
    {
        $name = '';
        for ($i = $index + 1; $i > 0; $i = intdiv($i - 1, 26)) {
            $name = chr(65 + ($i - 1) % 26).$name;
        }

        return $name;
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
