<?php

namespace App\Models;

/**
 * Begründung einer Budgetabweichung gegenüber dem Vorjahr, je Sachkonto (Gemeindeverordnung §13).
 *
 * @property string $id
 * @property string $budget_id
 * @property string $account_id
 * @property string $reason
 */
class BudgetAccountNote extends FinanceModel {}
