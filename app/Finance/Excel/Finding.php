<?php

namespace App\Finance\Excel;

/**
 * Hinweis aus der Prüfung einer Arbeitsmappe (Plausibilitätsprüfung beim Import).
 */
final readonly class Finding
{
    public const WARNING = 'warning';

    public const INFO = 'info';

    public function __construct(
        public string $level,
        public string $sheet,
        public ?string $cell,
        public string $message,
    ) {}

    public static function warning(string $sheet, ?string $cell, string $message): self
    {
        return new self(self::WARNING, $sheet, $cell, $message);
    }

    public static function info(string $sheet, ?string $cell, string $message): self
    {
        return new self(self::INFO, $sheet, $cell, $message);
    }

    /** @return array{level: string, sheet: string, cell: string|null, message: string} */
    public function toArray(): array
    {
        return ['level' => $this->level, 'sheet' => $this->sheet, 'cell' => $this->cell, 'message' => $this->message];
    }
}
