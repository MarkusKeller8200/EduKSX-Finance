<?php

namespace Tests\Feature;

use App\Data\Purposes;
use App\Data\TableTexts;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Testing\AssertsConformance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Konformitätstest der Plattform (DB-Standard E5, API-Standard D8) aus eduksx/core */
final class ConformanceTest extends TestCase
{
    use AssertsConformance, RefreshDatabase;

    public function test_database(): void
    {
        $this->assertDatabaseConforms(['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs']);
    }

    public function test_pflichtspalten(): void
    {
        $this->assertRequiredColumnsConform([...TableTexts::FRAMEWORK, 'user_roles']);   // Ausnahme: docs/DATENMODELL.md
    }

    public function test_beschreibungen(): void
    {
        $this->assertDescriptionsComplete(TableTexts::FRAMEWORK);
    }

    public function test_beschreibungen_stehen_im_datenmodell(): void
    {
        $document = (string) file_get_contents(base_path('docs/DATENMODELL.md'));
        $missing = [];
        foreach (TableTexts::descriptions() as $table => $texts) {
            $section = explode("\n## ", explode("\n## `{$table}`\n", $document, 2)[1] ?? '', 2)[0];
            foreach ($table === 'sessions' ? [] : array_keys($texts['columns']) as $column) {
                if (! str_contains($section, "| `{$column}` |")) {
                    $missing[] = "{$table}.{$column}";
                }
            }
        }
        $this->assertSame([], $missing, 'Spalten fehlen in docs/DATENMODELL.md');
    }

    public function test_api_basics(): void
    {
        $this->assertApiBasicsConform();
    }

    public function test_openapi(): void
    {
        $this->assertOpenApiConforms(base_path('openapi/finance-v1.json'));
    }

    public function test_platform(): void
    {
        $this->assertPlatformEndpointsConform();
    }

    public function test_data_classes(): void
    {
        $this->assertDataClassesComplete(['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs']);
    }

    public function test_zweck_fuer_jede_tabelle(): void
    {
        $ignore = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];
        $missing = [];
        foreach (Schema::getTables() as $table) {
            if (! in_array($table['name'], $ignore, true) && ! str_starts_with($table['name'], 'sqlite_') && ! in_array($table['name'], Purposes::tables(), true)) {
                $missing[] = $table['name'];
            }
        }
        $this->assertSame([], $missing, 'Tabellen ohne Zweck (DB-Standard B9)');
    }

    public function test_rollen(): void
    {
        $this->assertSame([], Abilities::problems());
        $this->assertRolesConform(base_path('docs/ROLLEN-RECHTE.md'));
    }

    public function test_klassifizierung(): void
    {
        $this->assertClassificationConforms(['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs']);
    }

    public function test_protokoll_maskiert_personendaten(): void
    {
        foreach (['single', 'daily', 'stderr'] as $channel) {
            Log::forgetChannel('eduksx_conformance'); // sonst schreibt der zweite Kanal in die erste Datei
            $this->assertLoggingMasksPersonalData($channel);
        }
    }
}
