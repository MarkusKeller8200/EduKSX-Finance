<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Belege als PDF: Datei in der privaten Ablage, verknüpft mit einer oder mehreren Rechnungen (aufgeteilte Rechnungen
 * teilen sich denselben Beleg). Beschreibung: docs/DATENMODELL.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('file_name', 255);
            $t->string('original_name', 255);
            $t->string('storage_path', 255);
            $t->string('mime_type', 100);
            $t->integer('size_bytes');
            $t->string('sha256', 64);
            $t->timestampTz('created_at')->nullable();
            $t->uuid('created_by_id')->nullable()->index();
            $t->timestampTz('updated_at')->nullable();
            $t->uuid('updated_by_id')->nullable()->index();
            $t->index(['organization_id', 'sha256']);
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
        });
        StrictSchema::harden('receipts', [
            'receipts_mime_type_check' => '"mime_type" = \'application/pdf\'',
            'receipts_size_bytes_check' => '"size_bytes" > 0',
        ]);

        StrictSchema::addColumns('invoices', function (Blueprint $t) {
            $t->uuid('receipt_id')->nullable();
            $t->index('receipt_id');
        }, references: ['receipt_id' => ['receipts', 'set null']]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropIndex(['receipt_id']);
        });
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::table('invoices', fn (Blueprint $t) => $t->dropForeign(['receipt_id']));
        }
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('receipt_id'));
        Schema::dropIfExists('receipts');
    }
};
