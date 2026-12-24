<?php

namespace App\Models;

/**
 * Bezeichnung eines Codes in einem Abschluss: Institution, Funktion, Dimension, Sachkonto, Vorhaben oder Bilanzkonto.
 *
 * @property string $id
 * @property string $statement_id
 * @property string $scheme
 * @property string $code Dimension als «1800/2»
 * @property string $name
 */
class StatementCode extends FinanceModel {}
