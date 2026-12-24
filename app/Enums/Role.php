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

    /** @return list<string> Rolle samt den enthaltenen Rollen (Tabelle user_roles) */
    public function withIncluded(): array
    {
        return match ($this) {
            self::Reader => ['reader'],
            self::Editor => ['reader', 'editor'],
            self::Admin => ['reader', 'editor', 'admin'],
        };
    }
}
