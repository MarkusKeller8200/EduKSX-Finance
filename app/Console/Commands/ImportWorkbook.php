<?php

namespace App\Console\Commands;

use App\Finance\ImportService;
use App\Models\Organization;
use App\Support\Tenant;
use Illuminate\Console\Command;
use RuntimeException;

/** Excel importieren ohne Oberfläche, z. B. beim Einrichten: php artisan finance:import Budget.xlsx */
final class ImportWorkbook extends Command
{
    protected $signature = 'finance:import {datei} {--ersetzen : bestehendes Jahr ersetzen}';

    protected $description = 'Budgeteingabe oder Rechnungskontrolle aus Excel importieren';

    public function handle(ImportService $service): int
    {
        $organization = Organization::query()->first();
        if ($organization === null) {
            $this->error('Zuerst ein Konto anlegen: php artisan finance:benutzer');

            return self::FAILURE;
        }
        $path = (string) $this->argument('datei');
        if (! is_file($path)) {
            $this->error("Datei nicht gefunden: {$path}");
            $this->line('Tipp: den vollständigen Pfad angeben, z. B. ~/Downloads/Budget.xlsx, oder die Datei ins Terminal ziehen.');

            return self::FAILURE;
        }
        try {
            $result = Tenant::run($organization->id, fn () => $service->import($path, basename($path), (bool) $this->option('ersetzen')));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("{$result['type']->label()} {$result['year']} importiert: ".collect($result['counts'])->map(fn ($n, $k) => "{$n} {$k}")->implode(', '));
        foreach ($result['findings'] as $finding) {
            $this->line(sprintf('  [%s] %s %s: %s', $finding['level'] === 'warning' ? 'Warnung' : 'Hinweis', $finding['sheet'], $finding['cell'] ?? '', $finding['message']));
        }

        return self::SUCCESS;
    }
}
