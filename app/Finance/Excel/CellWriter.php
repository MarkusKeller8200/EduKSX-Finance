<?php

namespace App\Finance\Excel;

use App\Workbook\XlsxSheet;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Schreibt Werte nur dann in eine Zelle, wenn sie sich vom Inhalt der Vorlage unterscheiden. So bleiben unveränderte
 * Zellen Byte für Byte original (inkl. exakter Nachkommastellen), und Formeln werden nie überschrieben.
 */
final class CellWriter
{
    public int $written = 0;

    public int $skippedFormulas = 0;

    public function text(XlsxSheet $sheet, string $address, ?string $value, ?string $styleFrom = null): void
    {
        if ($this->isFormula($sheet, $address)) {
            return;
        }
        $value = $value === null || trim($value) === '' ? null : $value;
        $current = $sheet->value($address);
        $currentText = $current === null ? null : ($current instanceof DateTimeInterface ? $current->format('Y-m-d') : (string) $current);
        if ($currentText !== null && in_array(trim($currentText), ['', '-'], true) && $value === null) {
            return;   // leer oder Platzhalter «-» in der Vorlage gilt als leer
        }
        if ($value === $currentText || ($value !== null && $currentText !== null && trim($value) === trim($currentText))) {
            return;
        }
        $sheet->setValue($address, $value, $styleFrom);
        $this->written++;
    }

    /** Text, der als Zahl gespeichert wird, wenn er nur aus Ziffern besteht (z. B. Rechnungsnummern). */
    public function textOrNumber(XlsxSheet $sheet, string $address, ?string $value, ?string $styleFrom = null): void
    {
        if ($value !== null && preg_match('/^[1-9]\d{0,14}$/', $value) === 1) {
            if ($this->isFormula($sheet, $address)) {
                return;
            }
            $current = $sheet->value($address);
            if (is_string($current) && trim($current) === $value) {
                return;   // in der Vorlage als Text gespeichert – so lassen
            }
            if ((is_int($current) || is_float($current)) && (string) (int) $current === $value) {
                return;
            }
            $sheet->setValue($address, (int) $value, $styleFrom);
            $this->written++;

            return;
        }
        $this->text($sheet, $address, $value, $styleFrom);
    }

    /** Zahl mit Skalierung (Rappen: 100, Tausendstel: 1000, Millionstel: 1 000 000). */
    public function scaled(XlsxSheet $sheet, string $address, ?int $value, int $scale, ?string $styleFrom = null): void
    {
        if ($this->isFormula($sheet, $address)) {
            return;
        }
        $current = $sheet->value($address);
        $currentScaled = is_int($current) || is_float($current) ? (int) round($current * $scale) : null;
        if ($current !== null && $currentScaled === null && $value === null) {
            return;   // Text in einer Zahlenspalte (z. B. «-») bleibt, solange nichts eingegeben ist
        }
        if ($currentScaled === $value) {
            return;
        }
        $number = $value === null ? null : $value / $scale;
        if ($number !== null && floor($number) === $number) {
            $number = (int) $number;
        }
        $sheet->setValue($address, $number, $styleFrom);
        $this->written++;
    }

    public function date(XlsxSheet $sheet, string $address, ?DateTimeInterface $value, ?string $styleFrom = null): void
    {
        if ($this->isFormula($sheet, $address)) {
            return;
        }
        $current = $sheet->value($address);
        $currentDate = $current instanceof DateTimeImmutable ? $current->format('Y-m-d') : null;
        if ($currentDate === $value?->format('Y-m-d') && ($current === null || $current instanceof DateTimeImmutable)) {
            return;
        }
        $sheet->setValue($address, $value === null ? null : new DateTimeImmutable($value->format('Y-m-d')), $styleFrom);
        $this->written++;
    }

    /** Markierung wie «X» (Kreditkarte): gesetzt oder leer. */
    public function mark(XlsxSheet $sheet, string $address, bool $value, ?string $styleFrom = null): void
    {
        if ($this->isFormula($sheet, $address)) {
            return;
        }
        $current = $sheet->text($address);
        if (($current !== null) === $value) {
            return;
        }
        $sheet->setValue($address, $value ? 'X' : null, $styleFrom);
        $this->written++;
    }

    private function isFormula(XlsxSheet $sheet, string $address): bool
    {
        if ($sheet->isFormula($address)) {
            $this->skippedFormulas++;

            return true;
        }

        return false;
    }
}
