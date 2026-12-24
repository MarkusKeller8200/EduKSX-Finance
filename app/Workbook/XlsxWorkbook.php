<?php

namespace App\Workbook;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Bestehende Excel-Arbeitsmappe (.xlsx) lesen und gezielt verändern, ohne sie neu aufzubauen.
 *
 * Grundsatz «originalgetreu»: Beim Speichern wird die Originaldatei kopiert und es werden nur die Teile ersetzt, die
 * sich geändert haben (Blätter mit neuen Werten, Kommentare und Zeichnungen bei eingefügten Zeilen, workbook.xml).
 * Formate, bedingte Formatierungen, Formeln, Kommentare, Bilder, Druckeinstellungen, Hyperlinks und Erweiterungen
 * bleiben Byte für Byte erhalten. Excel berechnet die Formeln beim Öffnen neu (fullCalcOnLoad).
 *
 * Ohne Zusatzpaket (XLSX = ZIP mit XML), mit Grenzen gegen übergrosse oder manipulierte Dateien.
 */
final class XlsxWorkbook
{
    public const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public const REL_WORKSHEET = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet';

    public const REL_HYPERLINK = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink';

    public const MAX_ENTRIES = 3000;

    public const MAX_UNPACKED_BYTES = 150 * 1024 * 1024;

    /** @var array<string, string> geänderte Teile: Pfad → Inhalt */
    private array $dirty = [];

    /** @var list<string> gelöschte Teile */
    private array $deleted = [];

    /** @var array<string, string> Blattname → Pfad des Teils */
    private array $sheetParts = [];

    /** @var array<string, XlsxSheet> */
    private array $sheets = [];

    /** @var list<string> */
    private array $sharedStrings = [];

    /** @var array<int, bool> Index des Zellformats → ist Datum */
    private array $dateStyles = [];

    private bool $date1904 = false;

    private function __construct(private readonly string $path, private readonly ZipArchive $zip) {}

    public static function open(string $path): self
    {
        if (! is_file($path)) {
            throw new RuntimeException("Die Datei «{$path}» wurde nicht gefunden.");
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Die Datei ist keine gültige Excel-Datei (.xlsx).');
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('Die Excel-Datei enthält zu viele Teile.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $total += (int) ($stat['size'] ?? 0);
            if ($total > self::MAX_UNPACKED_BYTES) {
                throw new RuntimeException('Die Excel-Datei ist entpackt zu gross.');
            }
        }
        $workbook = new self($path, $zip);
        $workbook->load();

        return $workbook;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** @return list<string> Blattnamen in der Reihenfolge der Arbeitsmappe */
    public function sheetNames(): array
    {
        return array_keys($this->sheetParts);
    }

    public function hasSheet(string $name): bool
    {
        return isset($this->sheetParts[$name]);
    }

    public function sheet(string $name): XlsxSheet
    {
        if (! isset($this->sheetParts[$name])) {
            throw new RuntimeException("Blatt «{$name}» fehlt in der Arbeitsmappe.");
        }

        return $this->sheets[$name] ??= new XlsxSheet($this, $name, $this->sheetParts[$name]);
    }

    public function sharedString(int $index): string
    {
        return $this->sharedStrings[$index] ?? '';
    }

    public function isDateStyle(int $style): bool
    {
        return $this->dateStyles[$style] ?? false;
    }

    public function isDate1904(): bool
    {
        return $this->date1904;
    }

    public function part(string $path): ?string
    {
        if (in_array($path, $this->deleted, true)) {
            return null;
        }
        if (isset($this->dirty[$path])) {
            return $this->dirty[$path];
        }
        $content = $this->zip->getFromName($path);

        return $content === false ? null : $content;
    }

    public function putPart(string $path, string $content): void
    {
        $this->dirty[$path] = $content;
        $this->deleted = array_values(array_diff($this->deleted, [$path]));
    }

    public function deletePart(string $path): void
    {
        unset($this->dirty[$path]);
        if (! in_array($path, $this->deleted, true)) {
            $this->deleted[] = $path;
        }
    }

    /** Pfad der Beziehungsdatei zu einem Teil, z. B. xl/worksheets/_rels/sheet1.xml.rels */
    public static function relsPath(string $partPath): string
    {
        return dirname($partPath).'/_rels/'.basename($partPath).'.rels';
    }

    /** Relativen Verweis (Target) zu einem Teilpfad auflösen. */
    public static function resolveTarget(string $fromPart, string $target): string
    {
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }
        $parts = explode('/', dirname($fromPart).'/'.$target);
        $stack = [];
        foreach ($parts as $part) {
            if ($part === '..') {
                array_pop($stack);
            } elseif ($part !== '.' && $part !== '') {
                $stack[] = $part;
            }
        }

        return implode('/', $stack);
    }

    /**
     * Beziehungen eines Teils.
     *
     * @return list<array{id: string, type: string, target: string, external: bool}>
     */
    public function relationships(string $partPath): array
    {
        $xml = $this->part(self::relsPath($partPath));
        if ($xml === null) {
            return [];
        }
        $dom = self::dom($xml);
        $out = [];
        foreach ($dom->getElementsByTagNameNS(self::NS_PKG_REL, 'Relationship') as $rel) {
            $out[] = [
                'id' => $rel->getAttribute('Id'),
                'type' => $rel->getAttribute('Type'),
                'target' => $rel->getAttribute('Target'),
                'external' => $rel->getAttribute('TargetMode') === 'External',
            ];
        }

        return $out;
    }

    /**
     * Zeilen einfügen – gleichzeitig in mehreren Blättern an derselben Stelle (z. B. Hilfstabelle und Kostenstellen
     * mit gleicher Zeilenstruktur). Alle Bezüge in allen Blättern, Namen, bedingte Formate, Zusammenführungen,
     * Hyperlinks, Kommentare und Zeichnungen werden nachgeführt. Die neuen Zeilen übernehmen Format und Formeln der
     * Zeile $atRow − 1 (wie «Zeilen einfügen» plus «Ausfüllen» in Excel); Werte werden nicht kopiert.
     *
     * Mit $extendAdjacent wachsen Bereiche, die direkt über $atRow enden (Summen einer Liste, an deren Ende
     * eingefügt wird) – die bestehenden Zeilen behalten so ihre Nummern.
     *
     * Mit $formulaTop sucht das Ausfüllen je Spalte die nächste Formel oberhalb (bis zu dieser Zeile), falls die
     * Zeile direkt darüber in dieser Spalte keine hat – z. B. eine leere Platzhalterzeile am Ende eines Blocks.
     *
     * @param  list<string>  $sheetNames
     */
    public function insertRows(array $sheetNames, int $atRow, int $count, bool $extendAdjacent = false, ?int $formulaTop = null): void
    {
        if ($count < 1) {
            return;
        }
        if ($atRow < 2) {
            throw new RuntimeException('Zeilen können erst ab Zeile 2 eingefügt werden.');
        }
        foreach ($sheetNames as $name) {
            $this->sheet($name)->shiftRowsDown($atRow, $count, $extendAdjacent);
        }
        foreach ($this->sheetNames() as $name) {
            $this->sheet($name)->shiftFormulaReferences($sheetNames, $atRow, $count, $extendAdjacent);
        }
        foreach ($sheetNames as $name) {
            $this->sheet($name)->fillInsertedRows($atRow, $count, $formulaTop);
            $this->shiftAnnotations($name, $atRow, $count);
        }
        $this->shiftDefinedNames($sheetNames, $atRow, $count, $extendAdjacent);
    }

    /**
     * Blatt kopieren und hinter $after einfügen, mit Formaten, Formeln, bedingten Formaten, Druckbereich und Links.
     * Bezüge des Blatts auf sich selbst zeigen danach auf die Kopie. Zeichnungen, Kommentare und Tabellen gehören fest zu
     * einem Blatt und werden nicht übernommen.
     */
    public function copySheet(string $source, string $name, string $after): XlsxSheet
    {
        if ($this->hasSheet($name) || ! $this->hasSheet($after)) {
            throw new RuntimeException("Blatt «{$name}» lässt sich nicht anlegen.");
        }
        $sourcePart = $this->sheet($source)->partPath();
        $dom = self::dom($this->sheet($source)->isDirty() ? $this->sheet($source)->toXml() : (string) $this->part($sourcePart));
        self::detachSheet($dom, self::quoted($source), self::quoted($name));

        $number = 1;
        while ($this->part("xl/worksheets/sheet{$number}.xml") !== null) {
            $number++;
        }
        $part = "xl/worksheets/sheet{$number}.xml";
        $this->putPart($part, (string) $dom->saveXML());

        $rels = $this->part(self::relsPath($sourcePart));
        if ($rels !== null) {
            $relDom = self::dom($rels);
            foreach (iterator_to_array($relDom->getElementsByTagNameNS(self::NS_PKG_REL, 'Relationship')) as $rel) {
                if ($rel->getAttribute('Type') !== self::REL_HYPERLINK) {
                    $rel->parentNode?->removeChild($rel);
                }
            }
            $this->putPart(self::relsPath($part), (string) $relDom->saveXML());
        }

        $types = (string) $this->part('[Content_Types].xml');
        $override = '<Override PartName="/'.$part.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $this->putPart('[Content_Types].xml', str_replace('</Types>', $override.'</Types>', $types));

        $this->registerSheet($source, $name, $after, "worksheets/sheet{$number}.xml");
        $parts = [];
        foreach ($this->sheetParts as $existing => $path) {
            $parts[$existing] = $path;
            if ($existing === $after) {
                $parts[$name] = $part;
            }
        }
        $this->sheetParts = $parts;

        return $this->sheet($name);
    }

    /** Blattname als Bezug in Formeln, z. B. '2130.3104'! */
    public static function quoted(string $sheet): string
    {
        return "'".str_replace("'", "''", $sheet)."'!";
    }

    /** Alles entfernen, was fest zum kopierten Blatt gehört, und Bezüge auf sich selbst umstellen. */
    private static function detachSheet(DOMDocument $dom, string $from, string $to): void
    {
        $xpath = self::xpath($dom);
        $xpath->registerNamespace('mc', 'http://schemas.openxmlformats.org/markup-compatibility/2006');
        $bound = ['m:drawing', 'm:legacyDrawing', 'm:legacyDrawingHF', 'm:drawingHF', 'm:picture', 'm:oleObjects', 'm:controls', 'm:tableParts', 'm:customProperties', 'm:webPublishItems', 'mc:AlternateContent', 'm:extLst/m:ext[.//@r:id]'];
        foreach (iterator_to_array($xpath->query('/m:worksheet/'.implode(' | /m:worksheet/', $bound)) ?: []) as $node) {
            if ($node instanceof DOMElement) {
                $node->parentNode?->removeChild($node);
            }
        }
        $empty = self::first($xpath, '/m:worksheet/m:extLst[not(*)]');
        if ($empty !== null) {
            $empty->parentNode?->removeChild($empty);
        }
        self::first($xpath, '/m:worksheet/m:pageSetup')?->removeAttributeNS(self::NS_REL, 'id');
        self::first($xpath, '/m:worksheet/m:sheetPr')?->removeAttribute('codeName');
        foreach ($xpath->query('/m:worksheet/m:sheetViews/m:sheetView') ?: [] as $view) {
            if ($view instanceof DOMElement) {
                $view->removeAttribute('tabSelected');
            }
        }
        foreach ($xpath->query('//m:f | //m:cfRule/m:formula | //m:formula1 | //m:formula2 | //xm:f') ?: [] as $formula) {
            if ($formula instanceof DOMElement && str_contains($formula->textContent, $from)) {
                $formula->textContent = str_replace($from, $to, $formula->textContent);
            }
        }
    }

    /** Neues Blatt in xl/workbook.xml eintragen; Namen je Blatt und aktives Blatt zählen nach Position. */
    private function registerSheet(string $source, string $name, string $after, string $target): void
    {
        $rels = self::dom((string) $this->part(self::relsPath('xl/workbook.xml')));
        $ids = array_column($this->relationships('xl/workbook.xml'), 'id');
        $next = 1;
        while (in_array('rIdF'.$next, $ids, true)) {
            $next++;
        }
        $rel = $rels->createElementNS(self::NS_PKG_REL, 'Relationship');
        foreach (['Id' => 'rIdF'.$next, 'Type' => self::REL_WORKSHEET, 'Target' => $target] as $attribute => $value) {
            $rel->setAttribute($attribute, $value);
        }
        $rels->documentElement?->appendChild($rel);
        $this->putPart(self::relsPath('xl/workbook.xml'), (string) $rels->saveXML());

        $dom = self::dom((string) $this->part('xl/workbook.xml'));
        $xpath = self::xpath($dom);
        $index = 0;
        $sheetId = 0;
        $position = 0;
        $sourceIndex = null;
        $anchor = null;
        foreach ($xpath->query('//m:sheets/m:sheet') ?: [] as $sheet) {
            if (! $sheet instanceof DOMElement) {
                continue;
            }
            $sheetId = max($sheetId, (int) $sheet->getAttribute('sheetId'));
            if ($sheet->getAttribute('name') === $source) {
                $sourceIndex = $index;
            }
            if ($sheet->getAttribute('name') === $after) {
                $anchor = $sheet;
                $position = $index + 1;
            }
            $index++;
        }
        if ($anchor === null) {
            throw new RuntimeException("Blatt «{$after}» fehlt in der Arbeitsmappe.");
        }
        $new = $dom->createElementNS(self::NS_MAIN, 'sheet');
        $new->setAttribute('name', $name);
        $new->setAttribute('sheetId', (string) ($sheetId + 1));
        $new->setAttributeNS(self::NS_REL, 'r:id', 'rIdF'.$next);
        $anchor->parentNode?->insertBefore($new, $anchor->nextSibling);

        foreach (iterator_to_array($xpath->query('//m:definedNames/m:definedName[@localSheetId]') ?: []) as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $local = (int) $node->getAttribute('localSheetId');
            if ($local >= $position) {
                $node->setAttribute('localSheetId', (string) ($local + 1));
            }
            if ($local === $sourceIndex) {
                $copy = $dom->createElementNS(self::NS_MAIN, 'definedName');
                foreach ($node->attributes as $attribute) {
                    $copy->setAttribute($attribute->nodeName, (string) $attribute->nodeValue);
                }
                $copy->setAttribute('localSheetId', (string) $position);
                $copy->appendChild($dom->createTextNode(str_replace(self::quoted($source), self::quoted($name), $node->textContent)));
                $node->parentNode?->insertBefore($copy, $node->nextSibling);
            }
        }
        foreach ($xpath->query('//m:bookViews/m:workbookView') ?: [] as $view) {
            foreach (['activeTab', 'firstSheet'] as $attribute) {
                if ($view instanceof DOMElement && $view->hasAttribute($attribute) && (int) $view->getAttribute($attribute) >= $position) {
                    $view->setAttribute($attribute, (string) ((int) $view->getAttribute($attribute) + 1));
                }
            }
        }
        $this->putPart('xl/workbook.xml', (string) $dom->saveXML());
    }

    /**
     * Speichern als neue Datei: Original kopieren, nur geänderte Teile ersetzen.
     */
    public function saveAs(string $target): void
    {
        foreach ($this->sheets as $sheet) {
            if ($sheet->isDirty()) {
                $this->putPart($sheet->partPath(), $sheet->toXml());
            }
        }
        $this->requestFullCalculation();

        if (! copy($this->path, $target)) {
            throw new RuntimeException('Die Exportdatei konnte nicht angelegt werden.');
        }
        $out = new ZipArchive;
        if ($out->open($target) !== true) {
            throw new RuntimeException('Die Exportdatei konnte nicht geöffnet werden.');
        }
        foreach ($this->deleted as $path) {
            $out->deleteName($path);
        }
        foreach ($this->dirty as $path => $content) {
            $out->addFromString($path, $content);
            $out->setCompressionName($path, ZipArchive::CM_DEFLATE);
        }
        $out->close();
    }

    public static function dom(string $xml): DOMDocument
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        if (! $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new RuntimeException('Ein Teil der Excel-Datei ist kein gültiges XML.');
        }

        return $dom;
    }

    /** Erstes Element zu einem XPath-Ausdruck oder null */
    public static function first(DOMXPath $xpath, string $expression): ?DOMElement
    {
        $nodes = $xpath->query($expression);
        $node = $nodes === false ? null : $nodes->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    public static function xpath(DOMDocument $dom): DOMXPath
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('m', self::NS_MAIN);
        $xpath->registerNamespace('r', self::NS_REL);
        $xpath->registerNamespace('pr', self::NS_PKG_REL);
        $xpath->registerNamespace('xm', 'http://schemas.microsoft.com/office/excel/2006/main');
        $xpath->registerNamespace('x14', 'http://schemas.microsoft.com/office/spreadsheetml/2009/9/main');
        $xpath->registerNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
        $xpath->registerNamespace('x', 'urn:schemas-microsoft-com:office:excel');
        $xpath->registerNamespace('v', 'urn:schemas-microsoft-com:vml');

        return $xpath;
    }

    private function load(): void
    {
        $workbookXml = $this->part('xl/workbook.xml') ?? throw new RuntimeException('xl/workbook.xml fehlt.');
        $workbook = self::dom($workbookXml);
        $xpath = self::xpath($workbook);
        $pr = self::first($xpath, '//m:workbookPr');
        $this->date1904 = $pr instanceof DOMElement && in_array($pr->getAttribute('date1904'), ['1', 'true'], true);

        $targets = [];
        foreach ($this->relationships('xl/workbook.xml') as $rel) {
            $targets[$rel['id']] = self::resolveTarget('xl/workbook.xml', $rel['target']);
        }
        foreach ($xpath->query('//m:sheets/m:sheet') ?: [] as $sheet) {
            if (! $sheet instanceof DOMElement) {
                continue;
            }
            $id = $sheet->getAttributeNS(self::NS_REL, 'id');
            if (isset($targets[$id]) && str_contains($targets[$id], 'worksheets/')) {
                $this->sheetParts[$sheet->getAttribute('name')] = $targets[$id];
            }
        }

        $shared = $this->part('xl/sharedStrings.xml');
        if ($shared !== null) {
            $dom = self::dom($shared);
            foreach ($dom->getElementsByTagNameNS(self::NS_MAIN, 'si') as $si) {
                $text = '';
                foreach ($si->getElementsByTagNameNS(self::NS_MAIN, 't') as $t) {
                    // Lautschrift (rPh) nicht mitlesen
                    if ($t->parentNode instanceof DOMElement && $t->parentNode->localName === 'rPh') {
                        continue;
                    }
                    $text .= $t->textContent;
                }
                $this->sharedStrings[] = $text;
            }
        }
        $this->loadDateStyles();
    }

    private function loadDateStyles(): void
    {
        $styles = $this->part('xl/styles.xml');
        if ($styles === null) {
            return;
        }
        $dom = self::dom($styles);
        $xpath = self::xpath($dom);
        $custom = [];
        foreach ($xpath->query('//m:numFmts/m:numFmt') ?: [] as $fmt) {
            if ($fmt instanceof DOMElement) {
                $custom[(int) $fmt->getAttribute('numFmtId')] = $fmt->getAttribute('formatCode');
            }
        }
        $index = 0;
        foreach ($xpath->query('//m:cellXfs/m:xf') ?: [] as $xf) {
            if ($xf instanceof DOMElement) {
                $id = (int) $xf->getAttribute('numFmtId');
                $this->dateStyles[$index] = self::isDateFormat($id, $custom[$id] ?? null);
            }
            $index++;
        }
    }

    private static function isDateFormat(int $id, ?string $code): bool
    {
        if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47)) {
            return true;
        }
        if ($code === null) {
            return false;
        }
        $clean = (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', $code);

        return preg_match('/[dmyhs]/i', $clean) === 1 && preg_match('/[0#?]/', $clean) !== 1;
    }

    private function requestFullCalculation(): void
    {
        $xml = $this->part('xl/workbook.xml');
        if ($xml === null) {
            return;
        }
        $dom = self::dom($xml);
        $xpath = self::xpath($dom);
        $calc = self::first($xpath, '//m:calcPr');
        if (! $calc instanceof DOMElement) {
            $calc = $dom->createElementNS(self::NS_MAIN, 'calcPr');
            $root = $dom->documentElement;
            // calcPr steht nach definedNames bzw. sheets
            $after = self::first($xpath, '//m:definedNames') ?? self::first($xpath, '//m:sheets');
            if ($root !== null && $after !== null) {
                $root->insertBefore($calc, $after->nextSibling);
            }
        }
        $calc->setAttribute('fullCalcOnLoad', '1');
        $this->putPart('xl/workbook.xml', (string) $dom->saveXML());

        // Berechnungskette neu aufbauen lassen, sie kann nach eingefügten Zeilen nicht mehr stimmen
        if ($this->part('xl/calcChain.xml') !== null) {
            $this->deletePart('xl/calcChain.xml');
            $this->removeRelationshipTo('xl/workbook.xml', 'calcChain.xml');
            $types = $this->part('[Content_Types].xml');
            if ($types !== null) {
                $this->putPart('[Content_Types].xml', (string) preg_replace('#<Override[^>]*PartName="/xl/calcChain\.xml"[^>]*/>#', '', $types));
            }
        }
    }

    private function removeRelationshipTo(string $partPath, string $targetSuffix): void
    {
        $relsPath = self::relsPath($partPath);
        $xml = $this->part($relsPath);
        if ($xml === null) {
            return;
        }
        $dom = self::dom($xml);
        foreach (iterator_to_array($dom->getElementsByTagNameNS(self::NS_PKG_REL, 'Relationship')) as $rel) {
            if (str_ends_with($rel->getAttribute('Target'), $targetSuffix)) {
                $rel->parentNode?->removeChild($rel);
            }
        }
        $this->putPart($relsPath, (string) $dom->saveXML());
    }

    /** @param list<string> $sheetNames */
    private function shiftDefinedNames(array $sheetNames, int $atRow, int $count, bool $extendAdjacent): void
    {
        $xml = $this->part('xl/workbook.xml');
        if ($xml === null) {
            return;
        }
        $dom = self::dom($xml);
        $xpath = self::xpath($dom);
        $names = $this->sheetNames();
        $changed = false;
        foreach ($xpath->query('//m:definedNames/m:definedName') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $local = $node->hasAttribute('localSheetId') ? ($names[(int) $node->getAttribute('localSheetId')] ?? '') : '';
            $new = FormulaShifter::shiftRows($node->textContent, $local, $sheetNames, $atRow, $count, $extendAdjacent);
            if ($new !== $node->textContent) {
                $node->textContent = $new;
                $changed = true;
            }
        }
        if ($changed) {
            $this->putPart('xl/workbook.xml', (string) $dom->saveXML());
        }
    }

    /** Kommentare (mit VML-Anker) und Zeichnungen eines Blatts nach eingefügten Zeilen nachführen. */
    private function shiftAnnotations(string $sheetName, int $atRow, int $count): void
    {
        $sheetPart = $this->sheetParts[$sheetName];
        foreach ($this->relationships($sheetPart) as $rel) {
            if ($rel['external']) {
                continue;
            }
            $target = self::resolveTarget($sheetPart, $rel['target']);
            $type = substr($rel['type'], (int) strrpos($rel['type'], '/') + 1);
            $xml = $this->part($target);
            if ($xml === null) {
                continue;
            }
            $new = match ($type) {
                'comments' => self::shiftCommentRefs($xml, $atRow, $count),
                'vmlDrawing' => self::shiftVmlAnchors($xml, $atRow, $count),
                'drawing' => self::shiftDrawingAnchors($xml, $atRow, $count),
                default => null,
            };
            if ($new !== null && $new !== $xml) {
                $this->putPart($target, $new);
            }
        }
    }

    private static function shiftCommentRefs(string $xml, int $atRow, int $count): string
    {
        $dom = self::dom($xml);
        foreach ($dom->getElementsByTagNameNS(self::NS_MAIN, 'comment') as $comment) {
            $comment->setAttribute('ref', FormulaShifter::shiftSqref($comment->getAttribute('ref'), $atRow, $count));
        }

        return (string) $dom->saveXML();
    }

    /** VML-Kommentarfelder: x:Row (ab 0) und x:Anchor (Spalte, dx, Zeile, dy, …) */
    private static function shiftVmlAnchors(string $xml, int $atRow, int $count): string
    {
        $zeroBased = $atRow - 1;
        $xml = (string) preg_replace_callback('#(<x:Row>)(\d+)(</x:Row>)#', fn (array $m) => $m[1].((int) $m[2] >= $zeroBased ? (int) $m[2] + $count : (int) $m[2]).$m[3], $xml);

        return (string) preg_replace_callback('#(<x:Anchor>)([^<]*)(</x:Anchor>)#', function (array $m) use ($zeroBased, $count): string {
            $values = array_map('trim', explode(',', $m[2]));
            if (count($values) === 8) {
                foreach ([2, 6] as $i) {
                    if ((int) $values[$i] >= $zeroBased) {
                        $values[$i] = (string) ((int) $values[$i] + $count);
                    }
                }
            }

            return $m[1].implode(', ', $values).$m[3];
        }, $xml);
    }

    private static function shiftDrawingAnchors(string $xml, int $atRow, int $count): string
    {
        $zeroBased = $atRow - 1;

        return (string) preg_replace_callback('#(<xdr:row>)(\d+)(</xdr:row>)#', fn (array $m) => $m[1].((int) $m[2] >= $zeroBased ? (int) $m[2] + $count : (int) $m[2]).$m[3], $xml);
    }
}
