<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anfangsstand EduKSX-Finance (DB-Standard 1.x): Organisation, Konten mit Rollen, Kostenstellen, Sachkonten,
 * Excel-Vorlagen, Budget mit Positionen je Kostenstelle und Vorjahreswerten, Rechnungskontrolle mit Rechnungen.
 * Beschreibungen der Tabellen und Spalten: docs/DATENMODELL.md. Beträge in Rappen (A4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name', 200);
            $t->uuid('platform_id')->nullable()->unique();
            $this->audit($t);
        });
        StrictSchema::harden('organizations', [
            'organizations_name_check' => 'length("name") between 1 and 200',
        ]);

        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id')->index();
            $t->string('name', 120);
            $t->string('email', 254)->unique();
            $t->string('password');
            $t->rememberToken();
            $t->timestampTz('last_login_at')->nullable();
            $this->audit($t);
            $t->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
        });
        StrictSchema::harden('users', [
            'users_name_check' => 'length("name") between 1 and 120',
            'users_email_check' => 'length("email") between 3 and 254',
        ]);

        Schema::create('user_roles', function (Blueprint $t) {
            $t->id();
            $t->uuid('user_id');
            $t->string('role', 20);
            $t->timestampTz('created_at')->nullable();
            $t->uuid('created_by_id')->nullable()->index();
            $t->unique(['user_id', 'role']);
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        StrictSchema::harden('user_roles', [
            'user_roles_role_check' => '"role" in (\'reader\', \'editor\', \'admin\')',
        ]);

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->uuid('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
        StrictSchema::harden('sessions');

        Schema::create('cost_centers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('code', 10);
            $t->string('name', 120);
            $t->string('short_name', 40);
            $t->string('location', 120)->nullable();
            $t->integer('sort_order')->default(0);
            $this->audit($t);
            $t->unique(['organization_id', 'code']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        StrictSchema::harden('cost_centers', [
            'cost_centers_code_check' => 'length("code") between 1 and 10',
        ]);

        Schema::create('accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('code', 20);
            $t->string('name', 200);
            $this->audit($t);
            $t->unique(['organization_id', 'code']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        StrictSchema::harden('accounts', [
            'accounts_code_check' => 'length("code") between 1 and 20',
        ]);

        Schema::create('workbook_templates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('template_type', 20);
            $t->string('original_name', 255);
            $t->string('storage_path', 255);
            $t->string('sha256', 64);
            $t->integer('size_bytes');
            $t->json('findings')->nullable();
            $this->audit($t, false);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        StrictSchema::harden('workbook_templates', [
            'workbook_templates_template_type_check' => '"template_type" in (\'budget\', \'ledger\')',
            'workbook_templates_size_bytes_check' => '"size_bytes" >= 0',
        ]);

        Schema::create('budgets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->integer('year');
            $t->string('title', 200);
            $t->uuid('workbook_template_id')->nullable()->index();
            $this->audit($t);
            $t->unique(['organization_id', 'year']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $t->foreign('workbook_template_id')->references('id')->on('workbook_templates')->nullOnDelete();
        });
        StrictSchema::harden('budgets', [
            'budgets_year_check' => '"year" between 2000 and 2100',
        ]);

        Schema::create('budget_positions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('budget_id');
            $t->uuid('account_id');
            $t->integer('position');
            $t->string('label', 300)->nullable();
            $t->string('remark', 500)->nullable();
            $t->string('detail', 300)->nullable();
            $t->integer('quantity_milli')->nullable();
            $t->bigInteger('unit_cost_cents')->nullable();
            $t->integer('factor_ppm')->nullable();
            $t->json('calculated_fields')->nullable();
            $this->audit($t);
            $t->unique(['budget_id', 'account_id', 'position']);
            $t->index(['organization_id', 'budget_id']);
            $t->index(['organization_id', 'account_id']);
            $t->foreign(['organization_id', 'budget_id'])->references(['organization_id', 'id'])->on('budgets')->cascadeOnDelete();
            $t->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
        });
        StrictSchema::harden('budget_positions', [
            'budget_positions_position_check' => '"position" between 1 and 999',
        ]);

        Schema::create('budget_position_amounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('budget_position_id');
            $t->uuid('cost_center_id');
            $t->bigInteger('amount_cents')->nullable();
            $t->integer('share_ppm')->nullable();
            $t->json('calculated_fields')->nullable();
            $this->audit($t);
            $t->unique(['budget_position_id', 'cost_center_id']);
            $t->index(['organization_id', 'cost_center_id']);
            $t->foreign('budget_position_id')->references('id')->on('budget_positions')->cascadeOnDelete();
            $t->foreign(['organization_id', 'cost_center_id'])->references(['organization_id', 'id'])->on('cost_centers')->restrictOnDelete();
        });
        StrictSchema::harden('budget_position_amounts', [
            'budget_position_amounts_share_ppm_check' => '"share_ppm" is null or "share_ppm" between -10000000 and 10000000',
        ]);

        Schema::create('budget_position_values', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id')->index();
            $t->uuid('budget_position_amount_id');
            $t->integer('year');
            $t->string('value_type', 20);
            $t->bigInteger('amount_cents');
            $this->audit($t);
            $t->unique(['budget_position_amount_id', 'year', 'value_type']);
            $t->foreign('budget_position_amount_id')->references('id')->on('budget_position_amounts')->cascadeOnDelete();
        });
        StrictSchema::harden('budget_position_values', [
            'budget_position_values_value_type_check' => '"value_type" in (\'budget\', \'actual\')',
            'budget_position_values_year_check' => '"year" between 2000 and 2100',
        ]);

        Schema::create('ledgers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->integer('year');
            $t->string('title', 200);
            $t->uuid('workbook_template_id')->nullable()->index();
            $this->audit($t);
            $t->unique(['organization_id', 'year']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $t->foreign('workbook_template_id')->references('id')->on('workbook_templates')->nullOnDelete();
        });
        StrictSchema::harden('ledgers', [
            'ledgers_year_check' => '"year" between 2000 and 2100',
        ]);

        Schema::create('ledger_accounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('ledger_id');
            $t->uuid('cost_center_id');
            $t->uuid('account_id');
            $t->string('title', 200);
            $t->string('overview_label', 200)->nullable();
            $t->bigInteger('budget_cents')->nullable();
            $this->audit($t);
            $t->unique(['ledger_id', 'cost_center_id', 'account_id']);
            $t->unique(['organization_id', 'id']);
            $t->index(['organization_id', 'ledger_id']);
            $t->index(['organization_id', 'cost_center_id']);
            $t->index(['organization_id', 'account_id']);
            $t->foreign(['organization_id', 'ledger_id'])->references(['organization_id', 'id'])->on('ledgers')->cascadeOnDelete();
            $t->foreign(['organization_id', 'cost_center_id'])->references(['organization_id', 'id'])->on('cost_centers')->restrictOnDelete();
            $t->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
        });
        StrictSchema::harden('ledger_accounts');

        Schema::create('invoices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('ledger_account_id');
            $t->date('invoiced_on')->nullable();
            $t->string('supplier', 200)->nullable();
            $t->string('invoice_number', 100)->nullable();
            $t->string('product', 500)->nullable();
            $t->bigInteger('amount_cents')->nullable();
            $t->bigInteger('planned_cents')->nullable();
            $t->boolean('is_credit_card')->default(false);
            $t->string('initials', 20)->nullable();
            $t->string('decision', 300)->nullable();
            $t->string('note', 1000)->nullable();
            $t->string('inventory_ref', 100)->nullable();
            $t->string('receipt_name', 300)->nullable();
            $t->string('receipt_url', 2000)->nullable();
            $t->uuid('split_group_id')->nullable()->index();
            $t->integer('sort_order')->default(0);
            $this->audit($t);
            $t->index(['organization_id', 'ledger_account_id']);
            $t->foreign(['organization_id', 'ledger_account_id'])->references(['organization_id', 'id'])->on('ledger_accounts')->cascadeOnDelete();
        });
        StrictSchema::harden('invoices', [
            'invoices_is_credit_card_check' => '"is_credit_card" in (0, 1)',
            'invoices_receipt_url_check' => '"receipt_url" is null or "receipt_url" like \'http%\' or "receipt_url" like \'../%\'',
        ]);
    }

    public function down(): void
    {
        foreach (['invoices', 'ledger_accounts', 'ledgers', 'budget_position_values', 'budget_position_amounts',
            'budget_positions', 'budgets', 'workbook_templates', 'accounts', 'cost_centers', 'sessions', 'user_roles',
            'users', 'organizations'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** Pflichtspalten Hauptobjekt (A3a): Zeitpunkte, handelnde Personen, optimistisches Sperren. */
    private function audit(Blueprint $t, bool $changeable = true): void
    {
        $t->timestampTz('created_at')->nullable();
        $t->uuid('created_by_id')->nullable()->index();
        $t->timestampTz('updated_at')->nullable();
        $t->uuid('updated_by_id')->nullable()->index();
        if ($changeable) {
            $t->integer('lock_version')->default(0);
        }
    }
};
