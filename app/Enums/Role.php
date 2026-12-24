<?php

namespace App\Enums;

/** Standardrollen (KONZEPT-ROLLEN RO1) */
enum Role: string
{
    case Reader = 'reader';
    case Editor = 'editor';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Reader => 'Lesen',
            self::Editor => 'Bearbeiten',
            self::Admin => 'Verwalten',
        };
    }
}
