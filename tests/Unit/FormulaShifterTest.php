<?php

namespace Tests\Unit;

use App\Workbook\CellRef;
use App\Workbook\FormulaShifter;
use PHPUnit\Framework\TestCase;

final class FormulaShifterTest extends TestCase
{
    public function test_spalten_und_adressen(): void
    {
        $this->assertSame(1, CellRef::columnIndex('A'));
        $this->assertSame(28, CellRef::columnIndex('AB'));
        $this->assertSame('AB', CellRef::columnLetters(28));
        $this->assertSame([3, 14], CellRef::split('$C$14'));
    }

    public function test_zeilen_einfuegen_verschiebt_bezuege_und_verlaengert_bereiche(): void
    {
        $this->assertSame('(SUM(E14:E72))-E73', FormulaShifter::shiftRows('(SUM(E14:E69))-E70', 'A', ['A'], 69, 3));
        $this->assertSame('E75', FormulaShifter::shiftRows('E72', 'A', ['A'], 69, 3));
        $this->assertSame('C8', FormulaShifter::shiftRows('C8', 'A', ['A'], 69, 3));
        // anderes Blatt nur, wenn es verschoben wurde
        $this->assertSame("'1130.3104'!C9+B70", FormulaShifter::shiftRows("'1130.3104'!C9+B70", 'Übersicht', ['1130.3104'], 20, 2));
        $this->assertSame("'1130.3104'!E74", FormulaShifter::shiftRows("'1130.3104'!E72", 'Übersicht', ['1130.3104'], 69, 2));
        $this->assertSame('Hilfstabelle!D90', FormulaShifter::shiftRows('Hilfstabelle!D88', 'X', ['Hilfstabelle'], 88, 2));
    }

    public function test_bereich_direkt_ueber_der_einfuegestelle_waechst_nur_auf_wunsch(): void
    {
        $this->assertSame('SUM(F83:F87)', FormulaShifter::shiftRows('SUM(F83:F87)', 'A', ['A'], 88, 3));
        $this->assertSame('SUM(F83:F90)', FormulaShifter::shiftRows('SUM(F83:F87)', 'A', ['A'], 88, 3, true));
        $this->assertSame('F83:F90 H91', FormulaShifter::shiftSqref('F83:F87 H88', 88, 3, true));
    }

    public function test_texte_und_funktionsnamen_bleiben(): void
    {
        $this->assertSame('LOG10(A12)&"B12"', FormulaShifter::shiftRows('LOG10(A10)&"B12"', 'A', ['A'], 5, 2));
        $this->assertSame('$N$10*P12', FormulaShifter::fillDown('$N$10*P10', 2));
        $this->assertSame('N$10', FormulaShifter::fillDown('N$10', 5));
        $this->assertSame('$A1+C1', FormulaShifter::fillRight('$A1+B1', 1));
    }
}
