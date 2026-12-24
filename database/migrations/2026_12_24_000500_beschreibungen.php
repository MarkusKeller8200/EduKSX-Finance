<?php

use App\Data\TableTexts;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;

/** Deutsche Beschreibungen als Kommentar in PostgreSQL (DB-Standard A8); SQLite kennt keine Kommentare. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (array_keys(TableTexts::descriptions()) as $table) {
            StrictSchema::comment($table);
        }
    }

    public function down(): void {}
};
