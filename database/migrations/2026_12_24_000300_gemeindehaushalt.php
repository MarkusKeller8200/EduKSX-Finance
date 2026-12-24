<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Budget und Jahresrechnung der ganzen Schulgemeinde (F19–F23): Abschluss, Bezeichnungen der Gliederungen, Zeilen.
 * Beschreibungen: docs/DATENMODELL.md. Beträge in Rappen (A4). Nur neue Tabellen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('kind', 20);
            $t->integer('year');
            $t->string('entity', 200);
            $t->string('original_name', 255);
            $t->string('storage_path', 300);
            $t->string('sha256', 64);
            $t->bigInteger('size_bytes');
            $t->text('page_map');
            $t->text('findings')->nullable();
            $t->integer('checks_passed')->default(0);
            $t->string('closing_institution', 4)->nullable();
            $t->string('closing_function', 4)->nullable();
            $t->timestampTz('edited_at')->nullable();
            $this->audit($t);
            $t->unique(['organization_id', 'kind', 'year']);
            $t->unique(['organization_id', 'id']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        StrictSchema::harden('statements', [
            'statements_kind_check' => '"kind" in (\'budget\', \'accounts\')',
            'statements_year_check' => '"year" between 2000 and 2100',
        ]);

        Schema::create('statement_codes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('statement_id');
            $t->string('scheme', 20);
            $t->string('code', 20);
            $t->string('name', 300);
            $this->audit($t);
            $t->unique(['statement_id', 'scheme', 'code']);
            $t->index(['organization_id', 'statement_id']);
            $t->foreign(['organization_id', 'statement_id'])->references(['organization_id', 'id'])->on('statements')->cascadeOnDelete();
        });
        StrictSchema::harden('statement_codes', [
            'statement_codes_scheme_check' => '"scheme" in (\'institution\', \'function\', \'dimension\', \'account\', \'project\', \'balance\')',
        ]);

        Schema::create('statement_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('statement_id');
            $t->string('section', 20);
            $t->string('institution_code', 4)->nullable();
            $t->string('function_code', 4)->nullable();
            $t->string('dimension_code', 20)->nullable();
            $t->string('account_code', 7);
            $t->string('project_code', 20)->nullable();
            $t->bigInteger('current_cents')->nullable();
            $t->bigInteger('compare_cents')->nullable();
            $t->bigInteger('prior_cents')->nullable();
            $t->string('note', 1000)->nullable();
            $this->audit($t);
            $t->index(['organization_id', 'statement_id', 'section']);
            $t->foreign(['organization_id', 'statement_id'])->references(['organization_id', 'id'])->on('statements')->cascadeOnDelete();
        });
        StrictSchema::harden('statement_lines', [
            'statement_lines_section_check' => '"section" in (\'er\', \'er_dim\', \'ir_vv\', \'ir_vv_dim\', \'ir_fv\', \'balance\')',
        ]);
    }

    public function down(): void
    {
        foreach (['statement_lines', 'statement_codes', 'statements'] as $table) {
            Schema::dropIfExists($table);
        }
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
