<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angaben zu Budget und Jahresrechnung der Schulgemeinde, die sich nicht rechnen lassen (F27).
 * Beschreibungen: docs/DATENMODELL.md. Nur eine neue Tabelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statement_inputs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('statement_id');
            $t->string('key', 30);
            $t->bigInteger('current_value')->nullable();
            $t->bigInteger('compare_value')->nullable();
            $t->bigInteger('prior_value')->nullable();
            $t->timestampTz('created_at')->nullable();
            $t->uuid('created_by_id')->nullable()->index();
            $t->timestampTz('updated_at')->nullable();
            $t->uuid('updated_by_id')->nullable()->index();
            $t->integer('lock_version')->default(0);
            $t->unique(['statement_id', 'key']);
            $t->index(['organization_id', 'statement_id']);
            $t->foreign(['organization_id', 'statement_id'])->references(['organization_id', 'id'])->on('statements')->cascadeOnDelete();
        });
        StrictSchema::harden('statement_inputs', []);
    }

    public function down(): void
    {
        Schema::dropIfExists('statement_inputs');
    }
};
