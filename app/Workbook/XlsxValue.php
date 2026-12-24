<?php

namespace App\Workbook;

/** Zahl für PlainXlsx, wahlweise als Formel mit bekanntem Ergebnis und als Anteil (0.18 = 18 %) */
final readonly class XlsxValue
{
    public function __construct(public int|float $value, public ?string $formula = null, public bool $percent = false) {}
}
