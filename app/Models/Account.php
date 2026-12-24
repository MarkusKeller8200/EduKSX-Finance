<?php

namespace App\Models;

/**
 * Sachkonto ohne Kostenstelle, z. B. 3104.00 «Digitale Lehrmittel». Vollständige Kontonummer = Kostenstelle.Konto.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 */
class Account extends FinanceModel
{
    /** Kontoart (vierstellig), z. B. 3104 aus 3104.00 */
    public function nature(): string
    {
        return explode('.', $this->code)[0];
    }
}
