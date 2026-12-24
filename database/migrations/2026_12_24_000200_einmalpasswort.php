<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Einmalpasswort: gesetzt, solange die Person noch kein eigenes Passwort gewählt hat (docs/DATENMODELL.md) */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestampTz('one_time_password_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('one_time_password_at'));
    }
};
