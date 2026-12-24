<?php

namespace App\Workbook;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;

/**
 * Ein Blatt einer XlsxWorkbook: Zellen lesen (Wert, Formel, Format) und gezielt schreiben.
 *
 * Geschriebene Zellen behalten ihr Zellformat (Attribut s); Texte werden als Inline-Text gespeichert, damit die
 * gemeinsame Texttabelle der Arbeitsmappe unverändert bleibt.
 */
final class XlsxSheet
{
    /** Reihenfolge der Kinder von <worksheet> nach ECMA-376 (für neu angelegte Elemente). */
    private const CHILD_ORDER = [
        'sheetPr', 'dimension', 'sheetViews', 'sheetFormatPr', 'cols', 'sheetData', 'sheetCalcPr', 'sheetProtection',
        'protectedRanges', 'scenarios', 'autoFilter', 'sortState', 'dataConsolidate', 'customSheetViews', 'mergeCells',
        'phoneticPr', 'conditionalFormatting', 'dataValidations', 'hyperlinks', 'printOptions', 'pageMargins',
        'pageSetup', 'headerFooter', 'rowBreaks', 'colBreaks', 'customProperties', 'cellWatches', 'ignoredErrors',
        'smartTags', 'drawing', 'legacyDrawing', 'legacyDrawingHF', 'drawingHF', 'picture', 'oleObjects', 'controls',
        'webPublishItems', 'tableParts', 'extLst',
    ];

    private ?DOMDocument $dom = null;

    private ?DOMXPath $xpath = null;

    private ?DOMElement $sheetData = null;

    /** @var array<int, DOMElement> Zeilennummer → <row> */
    private array $rows = [];

    private bool $dirty = false;

    /** @var array<string, array{0: string, 1: int, 2: int}> si → [Formel, Zeile, Spalte] der Masterzelle */
    private array $sharedFormulas = [];

    /** @var array{at: int, count: int}|null */
    private ?array $pendingFill = null;

    public function __construct(
        private readonly XlsxWorkbook $workbook,
        private readonly string $name,
        private readonly string $partPath,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function partPath(): string
    {
        return $this->partPath;
    }

    public function isDirty(): bool
    {
        return $this->dirty;
    }

    public function toXml(): string
    {
        return (string) $this->dom()->saveXML();
    }

    /** Höchste Zeilennummer mit Inhalt oder Format. */
    public function maxRow(): int
    {
        $this->dom();

        return $this->rows === [] ? 0 : max(array_keys($this->rows));
    }

    /** @return list<int> */
    public function rowNumbers(): array
    {
        $this->dom();
        $rows = array_keys($this->rows);
        sort($rows);

        return $rows;
    }

    /**
     * Gelesener Wert: Zahl (float|int), Text, bool, Datum (bei Datumsformat), null wenn leer. Bei Formeln der zuletzt
     * berechnete Wert aus der Datei.
     */
    public function value(string $address): int|float|string|bool|DateTimeImmutable|null
    {
        $cell = $this->cellElement($address, false);

        return $cell === null ? null : $this->readValue($cell);
    }

    /** Text der Zelle (Zahlen ohne Nachkommastellen-Rauschen), getrimmt; null wenn leer. */
    public function text(string $address): ?string
    {
        $value = $this->value($address);
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateTimeImmutable) {
            return $value->format('Y-m-d');
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int) $value;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    public function isFormula(string $address): bool
    {
        $cell = $this->cellElement($address, false);

        return $cell !== null && $this->firstChild($cell, 'f') !== null;
    }

    /** Formeltext ohne «=» (bei geteilten Formeln für diese Zelle übersetzt), sonst null. */
    public function formula(string $address): ?string
    {
        $cell = $this->cellElement($address, false);

        return $cell === null ? null : $this->formulaText($cell);
    }

    /** War die Zelle in der Vorlage eine Zahl, die gespeichert ist (kein Text)? */
    public function isNumeric(string $address): bool
    {
        $cell = $this->cellElement($address, false);
        if ($cell === null) {
            return false;
        }
        $type = $cell->getAttribute('t');

        return ($type === '' || $type === 'n') && $this->firstChild($cell, 'v') !== null;
    }

    public function style(string $address): int
    {
        $cell = $this->cellElement($address, false);

        return $cell === null ? 0 : (int) $cell->getAttribute('s');
    }

    /**
     * Wert schreiben. Das Zellformat bleibt; fehlt die Zelle, übernimmt sie das Format von $styleFrom (falls
     * angegeben). Eine Formel in der Zelle wird ersetzt – Aufrufer prüfen vorher mit isFormula().
     */
    public function setValue(string $address, int|float|string|bool|DateTimeInterface|null $value, ?string $styleFrom = null): void
    {
        $cell = $this->cellElement($address, true);
        if ($cell === null) {
            throw new RuntimeException("Zelle {$address} konnte nicht angelegt werden.");
        }
        if ($styleFrom !== null && $value !== null && $value !== '') {
            // Format übernehmen, wenn die Zelle keines hat oder ein Datum kein Datumsformat bekäme
            $own = (int) $cell->getAttribute('s');
            $style = $this->style($styleFrom);
            $needsDate = $value instanceof DateTimeInterface && ! $this->workbook->isDateStyle($own) && $this->workbook->isDateStyle($style);
            if ($style > 0 && ($own === 0 || $needsDate)) {
                $cell->setAttribute('s', (string) $style);
            }
        }
        while ($cell->firstChild !== null) {
            $cell->removeChild($cell->firstChild);
        }
        $cell->removeAttribute('t');
        $dom = $this->dom();

        if ($value === null || $value === '') {
            $this->dirty = true;

            return;
        }
        if ($value instanceof DateTimeInterface) {
            $value = $this->serialDate($value);
        }
        if (is_bool($value)) {
            $cell->setAttribute('t', 'b');
            $cell->appendChild($this->textElement('v', $value ? '1' : '0'));
        } elseif (is_int($value) || is_float($value)) {
            $cell->appendChild($this->textElement('v', self::number($value)));
        } else {
            $cell->setAttribute('t', 'inlineStr');
            $is = $dom->createElementNS(XlsxWorkbook::NS_MAIN, 'is');
            $t = $dom->createElementNS(XlsxWorkbook::NS_MAIN, 't');
            $t->appendChild($dom->createTextNode(self::cleanText($value)));
            if ($value !== trim($value) || str_contains($value, "\n")) {
                $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            }
            $is->appendChild($t);
            $cell->appendChild($is);
        }
        $this->dirty = true;
    }

    /** Formel schreiben (ohne «=»). */
    public function setFormula(string $address, string $formula): void
    {
        $this->setValue($address, null);
        $cell = $this->cellElement($address, true);
        $cell?->appendChild($this->textElement('f', $formula));
        $this->dirty = true;
    }

    /**
     * Hyperlinks dieses Blatts.
     *
     * @return array<string, string> Zelle → Adresse (nur externe Links)
     */
    public function hyperlinks(): array
    {
        $targets = [];
        foreach ($this->workbook->relationships($this->partPath) as $rel) {
            if ($rel['type'] === XlsxWorkbook::REL_HYPERLINK && $rel['external']) {
                $targets[$rel['id']] = $rel['target'];
            }
        }
        $out = [];
        foreach ($this->xpath()->query('/m:worksheet/m:hyperlinks/m:hyperlink') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }
            $id = $link->getAttributeNS(XlsxWorkbook::NS_REL, 'id');
            if ($id !== '' && isset($targets[$id])) {
                $ref = explode(':', $link->getAttribute('ref'))[0];
                $out[strtoupper($ref)] = $targets[$id];
            }
        }

        return $out;
    }

    /**
     * Externe Hyperlinks in einer Spalte zwischen zwei Zeilen ersetzen: bestehende Links dort entfernen, neue setzen.
     * Interne Links (z. B. «zurück zur Übersicht») und Links ausserhalb des Bereichs bleiben.
     *
     * @param  array<int, string>  $links  Zeile → Adresse
     */
    public function replaceHyperlinks(string $column, int $fromRow, int $toRow, array $links): void
    {
        $relsPath = XlsxWorkbook::relsPath($this->partPath);
        $relsXml = $this->workbook->part($relsPath)
            ?? '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="'.XlsxWorkbook::NS_PKG_REL.'"/>';
        $rels = XlsxWorkbook::dom($relsXml);
        $relRoot = $rels->documentElement ?? throw new RuntimeException('Beziehungen ohne Wurzel.');

        $container = XlsxWorkbook::first($this->xpath(), '/m:worksheet/m:hyperlinks');
        $columnIndex = CellRef::columnIndex($column);
        $removedIds = [];
        if ($container instanceof DOMElement) {
            foreach (iterator_to_array($container->childNodes) as $link) {
                if (! $link instanceof DOMElement || $link->localName !== 'hyperlink') {
                    continue;
                }
                $id = $link->getAttributeNS(XlsxWorkbook::NS_REL, 'id');
                if ($id === '') {
                    continue;   // interner Link
                }
                [$col, $row] = CellRef::split(explode(':', $link->getAttribute('ref'))[0]);
                if ($col === $columnIndex && $row >= $fromRow && $row <= $toRow) {
                    $removedIds[] = $id;
                    $container->removeChild($link);
                }
            }
        }
        $usedIds = [];
        foreach (iterator_to_array($rels->getElementsByTagNameNS(XlsxWorkbook::NS_PKG_REL, 'Relationship')) as $rel) {
            if (in_array($rel->getAttribute('Id'), $removedIds, true)) {
                $relRoot->removeChild($rel);
            } else {
                $usedIds[] = $rel->getAttribute('Id');
            }
        }

        if ($links !== []) {
            if (! $container instanceof DOMElement) {
                $container = $this->dom()->createElementNS(XlsxWorkbook::NS_MAIN, 'hyperlinks');
                $this->insertWorksheetChild($container);
            }
            $next = 1;
            ksort($links);
            foreach ($links as $row => $url) {
                while (in_array('rIdF'.$next, $usedIds, true)) {
                    $next++;
                }
                $id = 'rIdF'.$next;
                $usedIds[] = $id;
                $rel = $rels->createElementNS(XlsxWorkbook::NS_PKG_REL, 'Relationship');
                $rel->setAttribute('Id', $id);
                $rel->setAttribute('Type', XlsxWorkbook::REL_HYPERLINK);
                $rel->setAttribute('Target', $url);
                $rel->setAttribute('TargetMode', 'External');
                $relRoot->appendChild($rel);

                $link = $this->dom()->createElementNS(XlsxWorkbook::NS_MAIN, 'hyperlink');
                $link->setAttribute('ref', $column.$row);
                $link->setAttributeNS(XlsxWorkbook::NS_REL, 'r:id', $id);
                $container->appendChild($link);
            }
        }
        if ($container instanceof DOMElement && ! $container->hasChildNodes()) {
            $container->parentNode?->removeChild($container);
        }
        $this->workbook->putPart($relsPath, (string) $rels->saveXML());
        $this->dirty = true;
    }

    /**
     * Teil 1 von «Zeilen einfügen»: Zeilen ab $atRow verschieben und leere Zeilen anlegen. Bezüge in Formeln führt
     * XlsxWorkbook::insertRows() über alle Blätter nach, danach füllt fillInsertedRows() die neuen Zeilen.
     */
    public function shiftRowsDown(int $atRow, int $count, bool $extendAdjacent = false): void
    {
        $this->dom();
        $this->collectSharedFormulas();
        // geteilte Formeln vorher auflösen, damit verschobene und kopierte Zellen eigenständige Formeln haben
        $this->expandSharedFormulas();

        $rows = $this->rows;
        krsort($rows);
        $newRows = [];
        foreach ($rows as $number => $row) {
            if ($number < $atRow) {
                continue;
            }
            $target = $number + $count;
            $row->setAttribute('r', (string) $target);
            foreach ($this->cells($row) as $cell) {
                [$col] = CellRef::split($cell->getAttribute('r'));
                $cell->setAttribute('r', CellRef::address($col, $target));
            }
            $newRows[$target] = $row;
            unset($this->rows[$number]);
        }
        foreach ($newRows as $number => $row) {
            $this->rows[$number] = $row;
        }

        // Zusammenführungen, Hyperlinks, Datenüberprüfung, bedingte Formate, Filter, Seitenumbrüche
        $xpath = $this->xpath();
        foreach ($xpath->query('/m:worksheet/m:mergeCells/m:mergeCell | /m:worksheet/m:hyperlinks/m:hyperlink') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $node->setAttribute('ref', FormulaShifter::shiftSqref($node->getAttribute('ref'), $atRow, $count));
            }
        }
        foreach ($xpath->query('/m:worksheet/m:conditionalFormatting | /m:worksheet/m:dataValidations/m:dataValidation') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $node->setAttribute('sqref', FormulaShifter::shiftSqref($node->getAttribute('sqref'), $atRow, $count, $extendAdjacent));
            }
        }
        foreach ($xpath->query('//xm:sqref') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $node->textContent = FormulaShifter::shiftSqref($node->textContent, $atRow, $count, $extendAdjacent);
        }
        foreach ($xpath->query('/m:worksheet/m:autoFilter | /m:worksheet/m:dimension') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $node->setAttribute('ref', FormulaShifter::shiftSqref($node->getAttribute('ref'), $atRow, $count));
            }
        }
        foreach ($xpath->query('/m:worksheet/m:rowBreaks/m:brk') ?: [] as $node) {
            if ($node instanceof DOMElement && (int) $node->getAttribute('id') >= $atRow) {
                $node->setAttribute('id', (string) ((int) $node->getAttribute('id') + $count));
            }
        }
        $this->pendingFill = ['at' => $atRow, 'count' => $count];
        $this->dirty = true;
    }

    /**
     * Bezüge in allen Formeln dieses Blatts nachführen (auch bedingte Formate und Datenüberprüfung).
     *
     * @param  list<string>  $shiftedSheets
     */
    public function shiftFormulaReferences(array $shiftedSheets, int $atRow, int $count, bool $extendAdjacent = false): void
    {
        $xpath = $this->xpath();
        $this->collectSharedFormulas();
        $this->expandSharedFormulas();
        $changed = false;
        $nodes = $xpath->query('//m:sheetData/m:row/m:c/m:f | //m:cfRule/m:formula | //m:dataValidation/m:formula1 | //m:dataValidation/m:formula2 | //xm:f');
        foreach ($nodes ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if ($node->textContent !== '') {
                $new = FormulaShifter::shiftRows($node->textContent, $this->name, $shiftedSheets, $atRow, $count, $extendAdjacent);
                if ($new !== $node->textContent) {
                    $node->textContent = $new;
                    $changed = true;
                }
            }
            if (in_array($this->name, $shiftedSheets, true) && $node->hasAttribute('ref')) {
                $node->setAttribute('ref', FormulaShifter::shiftSqref($node->getAttribute('ref'), $atRow, $count));
                $changed = true;
            }
        }
        if ($changed) {
            $this->dirty = true;
        }
    }

    /**
     * Teil 2 von «Zeilen einfügen»: neue Zeilen mit dem Format der Zeile darüber füllen; Formeln je Spalte aus der
     * nächsten Zeile darüber, die in dieser Spalte eine Formel hat (höchstens bis $formulaTop, Abbruch bei einem
     * festen Wert), sonst nur aus der Zeile direkt darüber.
     */
    public function fillInsertedRows(int $atRow, int $count, ?int $formulaTop = null): void
    {
        if ($this->pendingFill === null) {
            return;
        }
        $this->pendingFill = null;
        $template = $this->rows[$atRow - 1] ?? null;
        $formulas = $this->formulaSources($atRow - 1, $formulaTop ?? $atRow - 1);
        $dom = $this->dom();
        for ($i = 0; $i < $count; $i++) {
            $number = $atRow + $i;
            $row = $dom->createElementNS(XlsxWorkbook::NS_MAIN, 'row');
            $row->setAttribute('r', (string) $number);
            $styles = [];
            if ($template !== null) {
                foreach (['s', 'customFormat', 'ht', 'customHeight', 'hidden', 'outlineLevel'] as $attribute) {
                    if ($template->hasAttribute($attribute)) {
                        $row->setAttribute($attribute, $template->getAttribute($attribute));
                    }
                }
                foreach ($this->cells($template) as $source) {
                    [$col] = CellRef::split($source->getAttribute('r'));
                    $styles[$col] = $source->getAttribute('s');
                }
            }
            $columns = array_unique(array_merge(array_keys($styles), array_keys($formulas)));
            sort($columns);
            foreach ($columns as $col) {
                $cell = $dom->createElementNS(XlsxWorkbook::NS_MAIN, 'c');
                $cell->setAttribute('r', CellRef::address($col, $number));
                if (($styles[$col] ?? '') !== '') {
                    $cell->setAttribute('s', $styles[$col]);
                }
                if (isset($formulas[$col])) {
                    [$formula, $sourceRow] = $formulas[$col];
                    $cell->appendChild($this->textElement('f', FormulaShifter::fillDown($formula, $number - $sourceRow)));
                }
                $row->appendChild($cell);
            }
            $this->placeRow($row, $number);
        }
        $this->dirty = true;
    }

    /**
     * Je Spalte die Formel der nächsten Zeile ab $from aufwärts bis $top.
     *
     * @return array<int, array{0: string, 1: int}> Spalte → [Formel, Zeile]
     */
    private function formulaSources(int $from, int $top): array
    {
        $found = [];
        $stopped = [];
        for ($r = $from; $r >= max(1, $top); $r--) {
            $row = $this->rows[$r] ?? null;
            if ($row === null) {
                continue;
            }
            foreach ($this->cells($row) as $cell) {
                [$col] = CellRef::split($cell->getAttribute('r'));
                if (isset($found[$col]) || isset($stopped[$col])) {
                    continue;
                }
                $formula = $this->formulaText($cell);
                if ($formula !== null) {
                    $found[$col] = [$formula, $r];
                } elseif ($this->readValue($cell) !== null) {
                    $stopped[$col] = true;   // fester Wert: keine Formelspalte
                }
            }
        }

        return $found;
    }

    private function textElement(string $name, string $text): DOMElement
    {
        $element = $this->dom()->createElementNS(XlsxWorkbook::NS_MAIN, $name);
        $element->appendChild($this->dom()->createTextNode($text));

        return $element;
    }

    private function dom(): DOMDocument
    {
        if ($this->dom !== null) {
            return $this->dom;
        }
        $xml = $this->workbook->part($this->partPath) ?? throw new RuntimeException("Blatt «{$this->name}» fehlt.");
        $this->dom = XlsxWorkbook::dom($xml);
        $this->xpath = XlsxWorkbook::xpath($this->dom);
        $data = XlsxWorkbook::first($this->xpath, '/m:worksheet/m:sheetData');
        if (! $data instanceof DOMElement) {
            throw new RuntimeException("Blatt «{$this->name}» ohne Zelldaten.");
        }
        $this->sheetData = $data;
        foreach ($data->childNodes as $row) {
            if ($row instanceof DOMElement && $row->localName === 'row') {
                $this->rows[(int) $row->getAttribute('r')] = $row;
            }
        }

        return $this->dom;
    }

    private function xpath(): DOMXPath
    {
        $this->dom();

        return $this->xpath ?? throw new RuntimeException('XPath fehlt.');
    }

    /** @return list<DOMElement> */
    private function cells(DOMElement $row): array
    {
        $cells = [];
        foreach ($row->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === 'c') {
                $cells[] = $node;
            }
        }

        return $cells;
    }

    private function firstChild(DOMElement $parent, string $name): ?DOMElement
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $name) {
                return $node;
            }
        }

        return null;
    }

    private function cellElement(string $address, bool $create): ?DOMElement
    {
        [$col, $rowNumber] = CellRef::split(strtoupper($address));
        $this->dom();
        $row = $this->rows[$rowNumber] ?? null;
        if ($row === null) {
            if (! $create) {
                return null;
            }
            $row = $this->dom()->createElementNS(XlsxWorkbook::NS_MAIN, 'row');
            $row->setAttribute('r', (string) $rowNumber);
            $this->placeRow($row, $rowNumber);
        }
        $before = null;
        foreach ($this->cells($row) as $cell) {
            $ref = $cell->getAttribute('r');
            [$cellCol] = $ref === '' ? [0] : CellRef::split($ref);
            if ($cellCol === $col) {
                return $cell;
            }
            if ($cellCol > $col) {
                $before = $cell;
                break;
            }
        }
        if (! $create) {
            return null;
        }
        $cell = $this->dom()->createElementNS(XlsxWorkbook::NS_MAIN, 'c');
        $cell->setAttribute('r', CellRef::address($col, $rowNumber));
        if (! $cell->hasAttribute('s') && $row->hasAttribute('s') && $row->getAttribute('customFormat') === '1') {
            $cell->setAttribute('s', $row->getAttribute('s'));
        }
        $row->insertBefore($cell, $before);
        $row->removeAttribute('spans');

        return $cell;
    }

    private function placeRow(DOMElement $row, int $number): void
    {
        $before = null;
        $candidates = array_filter(array_keys($this->rows), fn (int $r) => $r > $number);
        if ($candidates !== []) {
            $before = $this->rows[min($candidates)];
        }
        $this->sheetData?->insertBefore($row, $before);
        $this->rows[$number] = $row;
    }

    private function insertWorksheetChild(DOMElement $child): void
    {
        $root = $this->dom()->documentElement ?? throw new RuntimeException('Blatt ohne Wurzel.');
        $position = array_search($child->localName, self::CHILD_ORDER, true);
        $before = null;
        foreach ($root->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $index = array_search($node->localName, self::CHILD_ORDER, true);
            if ($index !== false && $position !== false && $index > $position) {
                $before = $node;
                break;
            }
        }
        $root->insertBefore($child, $before);
    }

    private function readValue(DOMElement $cell): int|float|string|bool|DateTimeImmutable|null
    {
        $type = $cell->getAttribute('t');
        if ($type === 'inlineStr') {
            $is = $this->firstChild($cell, 'is');

            return $is === null ? null : self::richText($is);
        }
        $v = $this->firstChild($cell, 'v');
        if ($v === null) {
            return null;
        }
        $raw = $v->textContent;

        return match ($type) {
            's' => $this->workbook->sharedString((int) $raw),
            'str', 'e' => $raw,
            'b' => $raw === '1',
            default => $this->numeric($raw, (int) $cell->getAttribute('s')),
        };
    }

    private function numeric(string $raw, int $style): int|float|DateTimeImmutable|null
    {
        if (! is_numeric($raw)) {
            return null;
        }
        $number = (float) $raw;
        if ($this->workbook->isDateStyle($style)) {
            return $this->dateFromSerial($number);
        }

        return floor($number) === $number && abs($number) < PHP_INT_MAX ? (int) $number : $number;
    }

    private function dateFromSerial(float $serial): DateTimeImmutable
    {
        $base = new DateTimeImmutable($this->workbook->isDate1904() ? '1904-01-01' : '1899-12-30', new DateTimeZone('UTC'));
        $days = (int) floor($serial);
        $seconds = (int) round(($serial - $days) * 86400);

        return $base->modify("+{$days} days")->modify("+{$seconds} seconds");
    }

    private function serialDate(DateTimeInterface $date): float
    {
        $base = new DateTimeImmutable($this->workbook->isDate1904() ? '1904-01-01' : '1899-12-30', new DateTimeZone('UTC'));
        $day = new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC'));
        $days = (int) $base->diff($day)->format('%r%a');
        $seconds = (int) $date->format('H') * 3600 + (int) $date->format('i') * 60 + (int) $date->format('s');

        return $days + $seconds / 86400;
    }

    private static function richText(DOMElement $is): string
    {
        $text = '';
        foreach ($is->getElementsByTagNameNS(XlsxWorkbook::NS_MAIN, 't') as $t) {
            if ($t->parentNode instanceof DOMElement && $t->parentNode->localName === 'rPh') {
                continue;
            }
            $text .= $t->textContent;
        }

        return $text;
    }

    private function formulaText(DOMElement $cell): ?string
    {
        $f = $this->firstChild($cell, 'f');
        if ($f === null) {
            return null;
        }
        if ($f->textContent !== '') {
            return $f->textContent;
        }
        if ($f->getAttribute('t') === 'shared') {
            $this->collectSharedFormulas();
            $master = $this->sharedFormulas[$f->getAttribute('si')] ?? null;
            if ($master !== null) {
                [$col, $row] = CellRef::split($cell->getAttribute('r'));

                return self::translate($master[0], $row - $master[1], $col - $master[2]);
            }
        }

        return null;
    }

    private function collectSharedFormulas(): void
    {
        if ($this->sharedFormulas !== []) {
            return;
        }
        foreach ($this->xpath()->query('//m:sheetData/m:row/m:c/m:f[@t="shared"][@ref]') ?: [] as $f) {
            if ($f instanceof DOMElement && $f->parentNode instanceof DOMElement) {
                [$col, $row] = CellRef::split($f->parentNode->getAttribute('r'));
                $this->sharedFormulas[$f->getAttribute('si')] = [$f->textContent, $row, $col];
            }
        }
    }

    /** Geteilte Formeln in eigenständige Formeln umwandeln (vor dem Verschieben von Zeilen). */
    private function expandSharedFormulas(): void
    {
        if ($this->sharedFormulas === []) {
            return;
        }
        foreach ($this->xpath()->query('//m:sheetData/m:row/m:c/m:f[@t="shared"]') ?: [] as $f) {
            if (! $f instanceof DOMElement || ! $f->parentNode instanceof DOMElement) {
                continue;
            }
            $text = $this->formulaText($f->parentNode);
            $f->removeAttribute('t');
            $f->removeAttribute('si');
            $f->removeAttribute('ref');
            if ($text !== null) {
                $f->textContent = $text;
            }
        }
        $this->sharedFormulas = [];
        $this->dirty = true;
    }

    /** Formel einer geteilten Gruppe für eine andere Zelle übersetzen (relative Teile in Zeile und Spalte). */
    private static function translate(string $formula, int $rowDelta, int $colDelta): string
    {
        $formula = FormulaShifter::fillDown($formula, $rowDelta);
        if ($colDelta === 0) {
            return $formula;
        }

        return FormulaShifter::fillRight($formula, $colDelta);
    }

    private static function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        $text = rtrim(rtrim(sprintf('%.10F', round($value, 10)), '0'), '.');

        return $text === '-0' || $text === '' ? '0' : $text;
    }

    private static function cleanText(string $value): string
    {
        // Steuerzeichen, die XML nicht erlaubt
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value);
    }

    /** Für Tests: Knoten der Zelle */
    public function debugCell(string $address): ?DOMNode
    {
        return $this->cellElement($address, false);
    }
}
