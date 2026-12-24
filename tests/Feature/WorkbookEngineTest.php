<?php

namespace Tests\Feature;

use App\Workbook\XlsxWorkbook;
use DateTimeImmutable;
use Tests\TestCase;
use ZipArchive;

final class WorkbookEngineTest extends TestCase
{
    private function copy(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wb-').'.xlsx';
        copy($this->fixture('abrechnung-beispiel.xlsx'), $path);

        return $path;
    }

    public function test_liest_werte_formeln_daten_und_links(): void
    {
        $wb = XlsxWorkbook::open($this->fixture('abrechnung-beispiel.xlsx'));
        $sheet = $wb->sheet('2130.3104');
        $this->assertEquals(new DateTimeImmutable('2026-02-03', new \DateTimeZone('UTC')), $sheet->value('A14'));
        $this->assertSame('E27', $sheet->formula('C9'));
        $this->assertSame(420.5, $sheet->value('E14'));
        $this->assertSame('https://example.org/belege/2026-02-03_lizenzen.pdf', $sheet->hyperlinks()['K14']);
    }

    public function test_unveraendert_gespeichert_bleiben_blaetter_gleich(): void
    {
        $source = $this->fixture('abrechnung-beispiel.xlsx');
        $wb = XlsxWorkbook::open($source);
        $wb->sheet('2130.3104')->value('A14');
        $target = tempnam(sys_get_temp_dir(), 'out-').'.xlsx';
        $wb->saveAs($target);

        $a = new ZipArchive;
        $a->open($source);
        $b = new ZipArchive;
        $b->open($target);
        for ($i = 0; $i < $a->numFiles; $i++) {
            $name = (string) $a->getNameIndex($i);
            if (str_starts_with($name, 'xl/worksheets/')) {
                $this->assertSame($a->getFromName($name), $b->getFromName($name), $name);
            }
        }
        $this->assertStringContainsString('fullCalcOnLoad="1"', (string) $b->getFromName('xl/workbook.xml'));
    }

    public function test_schreiben_und_zeilen_einfuegen(): void
    {
        $wb = XlsxWorkbook::open($this->fixture('abrechnung-beispiel.xlsx'));
        $sheet = $wb->sheet('2130.3104');
        $sheet->setValue('B17', 'Müller & Söhne <AG>');
        $sheet->setValue('E17', 99.95, 'E14');
        $sheet->setValue('A17', new DateTimeImmutable('2026-05-01'), 'A14');
        $sheet->replaceHyperlinks('K', 14, 24, [17 => 'https://example.org/neu.pdf?a=1&b=2']);
        $wb->insertRows(['2130.3104'], 25, 3, true, 14);
        $target = tempnam(sys_get_temp_dir(), 'out-').'.xlsx';
        $wb->saveAs($target);

        $check = XlsxWorkbook::open($target);
        $s = $check->sheet('2130.3104');
        $this->assertSame('Müller & Söhne <AG>', $s->value('B17'));
        $this->assertSame(99.95, $s->value('E17'));
        $this->assertSame('2026-05-01', $s->text('A17'));
        $this->assertSame('(SUM(E14:E27))-E28', $s->formula('E30'));
        $this->assertSame('E30', $s->formula('C9'));
        $this->assertSame('Differenz', $s->value('A28'));
        $links = array_filter($s->hyperlinks(), fn ($cell) => str_starts_with($cell, 'K'), ARRAY_FILTER_USE_KEY);
        $this->assertSame(['K17' => 'https://example.org/neu.pdf?a=1&b=2'], $links);
        // Übersicht verweist weiter auf C8/C9 (oberhalb der Einfügestelle)
        $this->assertStringContainsString("'2130.3104'!C9", (string) $check->sheet('Übersicht')->formula('G7'));
    }

    public function test_lehnt_kaputte_dateien_ab(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bad-');
        file_put_contents($path, 'keine zip-datei');
        $this->expectException(\RuntimeException::class);
        XlsxWorkbook::open($path);
    }
}
