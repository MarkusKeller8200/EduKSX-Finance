<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL: alle Tabellen im Schema des Moduls «finance» (DB-Standard E2). SQLite kennt keine Schemas; die Datei
 * heisst finance.sqlite.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('create schema if not exists finance');
        }
    }

    public function down(): void
    {
        // Schema bleibt (kann Daten anderer Versionen enthalten)
    }
};
