<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRM2 (Gemeindegesetz Kanton Zürich): Funktion je Kostenstelle, Budget mit Beschluss, Begründungen, Nachtragskredite
 * je Konto, Verpflichtungskredite mit Zusatzkrediten und Abrechnung. Nur neue Tabellen und Spalten (abwärtskompatibel).
 * Beschreibungen: docs/DATENMODELL.md. Beträge in Rappen (A4).
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('cost_centers', function (Blueprint $t) {
            $t->string('function_code', 4)->nullable();
        }, ['function_code' => ['cost_centers_function_code_check', '"function_code" is null or length("function_code") = 4']]);

        StrictSchema::addColumns('budgets', function (Blueprint $t) {
            $t->string('status', 20)->default('draft');
            $t->date('decided_on')->nullable();
            $t->string('decided_by', 120)->nullable();
            $t->string('decision_ref', 120)->nullable();
        }, ['status' => ['budgets_status_check', '"status" in (\'draft\', \'submitted\', \'approved\')']]);

        StrictSchema::addColumns('ledger_accounts', function (Blueprint $t) {
            $t->string('overrun_reason', 1000)->nullable();
        });

        Schema::create('budget_account_notes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('budget_id');
            $t->uuid('account_id');
            $t->string('reason', 1000);
            $this->audit($t);
            $t->unique(['budget_id', 'account_id']);
            $t->index(['organization_id', 'budget_id']);
            $t->index(['organization_id', 'account_id']);
            $t->foreign(['organization_id', 'budget_id'])->references(['organization_id', 'id'])->on('budgets')->cascadeOnDelete();
            $t->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
        });
        StrictSchema::harden('budget_account_notes', [
            'budget_account_notes_reason_check' => 'length("reason") between 1 and 1000',
        ]);

        Schema::create('supplementary_credits', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('ledger_account_id');
            $t->bigInteger('amount_cents');
            $t->date('decided_on');
            $t->string('decided_by', 120);
            $t->string('decision_ref', 120)->nullable();
            $t->string('reason', 1000);
            $this->audit($t);
            $t->index(['organization_id', 'ledger_account_id']);
            $t->foreign(['organization_id', 'ledger_account_id'])->references(['organization_id', 'id'])->on('ledger_accounts')->restrictOnDelete();
        });
        StrictSchema::harden('supplementary_credits', [
            'supplementary_credits_amount_cents_check' => '"amount_cents" > 0',
            'supplementary_credits_reason_check' => 'length("reason") between 1 and 1000',
        ]);

        Schema::create('commitment_credits', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('number', 40);
            $t->string('name', 200);
            $t->string('credit_type', 20);
            $t->string('expense_kind', 20);
            $t->bigInteger('gross_cents');
            $t->bigInteger('contributions_cents')->default(0);
            $t->bigInteger('prior_expense_cents')->default(0);
            $t->bigInteger('prior_income_cents')->default(0);
            $t->date('decided_on');
            $t->string('decided_by', 120);
            $t->string('decision_ref', 120)->nullable();
            $t->string('note', 1000)->nullable();
            $t->string('status', 20)->default('open');
            $t->date('settled_on')->nullable();
            $t->date('accepted_on')->nullable();
            $t->string('accepted_by', 120)->nullable();
            $t->string('settlement_reason', 1000)->nullable();
            $this->audit($t);
            $t->unique(['organization_id', 'number']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        StrictSchema::harden('commitment_credits', [
            'commitment_credits_number_check' => 'length("number") between 1 and 40',
            'commitment_credits_credit_type_check' => '"credit_type" in (\'object\', \'framework\')',
            'commitment_credits_expense_kind_check' => '"expense_kind" in (\'new\', \'tied\')',
            'commitment_credits_gross_cents_check' => '"gross_cents" > 0',
            'commitment_credits_contributions_cents_check' => '"contributions_cents" >= 0 and "contributions_cents" <= "gross_cents"',
            'commitment_credits_status_check' => '"status" in (\'open\', \'settled\')',
            'commitment_credits_settled_on_check' => '("status" = \'settled\') = ("settled_on" is not null)',
        ]);

        Schema::create('commitment_supplements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('commitment_credit_id');
            $t->bigInteger('amount_cents');
            $t->date('decided_on');
            $t->string('decided_by', 120);
            $t->string('decision_ref', 120)->nullable();
            $t->string('reason', 1000);
            $this->audit($t);
            $t->index(['organization_id', 'commitment_credit_id']);
            $t->foreign(['organization_id', 'commitment_credit_id'])->references(['organization_id', 'id'])->on('commitment_credits')->cascadeOnDelete();
        });
        StrictSchema::harden('commitment_supplements', [
            'commitment_supplements_amount_cents_check' => '"amount_cents" > 0',
            'commitment_supplements_reason_check' => 'length("reason") between 1 and 1000',
        ]);

        StrictSchema::addColumns('invoices', function (Blueprint $t) {
            $t->uuid('commitment_credit_id')->nullable();
            $t->index('commitment_credit_id');
        }, references: ['commitment_credit_id' => ['commitment_credits', 'restrict']]);

        // Zweiter Faktor für die Administration (KONZEPT-ANMELDUNG §3), Geheimnisse verschlüsselt
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->text('two_factor_secret')->nullable();
            $t->text('two_factor_recovery_codes')->nullable();
            $t->timestampTz('two_factor_confirmed_at')->nullable();
            $t->bigInteger('two_factor_last_step')->nullable();
            $t->timestampTz('disabled_at')->nullable();
        });
    }

    public function down(): void
    {
        $pgsql = Schema::getConnection()->getDriverName() === 'pgsql';
        Schema::table('invoices', fn (Blueprint $t) => $t->dropIndex(['commitment_credit_id']));
        if ($pgsql) {
            Schema::table('invoices', fn (Blueprint $t) => $t->dropForeign(['commitment_credit_id']));
        }
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('commitment_credit_id'));
        foreach (['commitment_supplements', 'commitment_credits', 'supplementary_credits', 'budget_account_notes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step', 'disabled_at']));
        Schema::table('ledger_accounts', fn (Blueprint $t) => $t->dropColumn('overrun_reason'));
        Schema::table('budgets', fn (Blueprint $t) => $t->dropColumn(['status', 'decided_on', 'decided_by', 'decision_ref']));
        Schema::table('cost_centers', fn (Blueprint $t) => $t->dropColumn('function_code'));
    }

    /** Pflichtspalten (A3a) */
    private function audit(Blueprint $t): void
    {
        $t->timestampTz('created_at')->nullable();
        $t->uuid('created_by_id')->nullable()->index();
        $t->timestampTz('updated_at')->nullable();
        $t->uuid('updated_by_id')->nullable()->index();
        $t->integer('lock_version')->default(0);
    }
};
