<?php

namespace App\Statements;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Werkzeuge für PDF-Dateien: Wörter mit Position lesen (poppler) und Seiten zusammensetzen (qpdf). Aufruf ohne Shell
 * und mit Zeitgrenze, weil die Dateien von aussen kommen.
 *
 * @phpstan-type Word array{x: float, right: float, y: float, text: string}
 */
final class PdfTools
{
    private const MAX_PAGES = 400;

    /**
     * Zeilen je Seite, Wörter von links nach rechts.
     *
     * @return list<list<list<Word>>>
     */
    public static function pages(string $path): array
    {
        $xml = self::run(['pdftotext', '-q', '-l', (string) (self::MAX_PAGES + 1), '-bbox', $path, '-'], 'Das PDF lässt sich nicht lesen.');
        $pages = array_slice(explode('<page ', $xml), 1);
        if (count($pages) > self::MAX_PAGES) {
            throw new RuntimeException('Das PDF hat mehr als '.self::MAX_PAGES.' Seiten.');
        }

        return array_map(self::rows(...), $pages);
    }

    /**
     * Seiten aus mehreren Dateien zu einer Datei verbinden.
     *
     * @param  list<array{string, string}>  $parts  Datei und Seitenbereich, z. B. «3-7»
     */
    public static function merge(array $parts, string $target): void
    {
        $arguments = ['qpdf', '--warning-exit-0', '--empty', '--pages'];
        foreach ($parts as [$file, $range]) {
            array_push($arguments, $file, $range);
        }
        self::run([...$arguments, '--', $target], 'Das PDF lässt sich nicht zusammensetzen.');
    }

    /** @return list<list<Word>> */
    private static function rows(string $page): array
    {
        preg_match_all('/<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)<\/word>/s', $page, $matches, PREG_SET_ORDER);
        $words = array_map(fn (array $m) => [
            'x' => (float) $m[1], 'right' => (float) $m[3], 'y' => ((float) $m[2] + (float) $m[4]) / 2,
            'text' => str_replace("\u{2011}", '-', html_entity_decode($m[5], ENT_QUOTES | ENT_XML1, 'UTF-8')),
        ], $matches);
        usort($words, fn (array $a, array $b) => $a['y'] <=> $b['y']);
        $rows = [];
        $y = null;
        foreach ($words as $word) {
            if ($y === null || abs($word['y'] - $y) >= 3) {
                $rows[] = [];
                $y = $word['y'];
            }
            $rows[count($rows) - 1][] = $word;
        }
        foreach ($rows as &$row) {
            usort($row, fn (array $a, array $b) => $a['x'] <=> $b['x']);
        }

        return $rows;
    }

    /** @param  list<string>  $command */
    private static function run(array $command, string $error): string
    {
        try {
            $result = Process::timeout(60)->run($command);
        } catch (ProcessTimedOutException) {
            throw new RuntimeException($error);
        }
        if (! $result->successful()) {
            throw new RuntimeException($error);
        }

        return $result->output();
    }
}
