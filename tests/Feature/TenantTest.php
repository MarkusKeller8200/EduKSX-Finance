<?php

namespace Tests\Feature;

use App\Finance\ImportService;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\Organization;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** DB-Standard B1 Regel 5: zwei Organisationen, keine Abfrage liefert Daten der anderen. */
final class TenantTest extends TestCase
{
    use RefreshDatabase;

    public function test_zwei_organisationen_sind_getrennt(): void
    {
        $a = $this->user('admin');
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'a.xlsx');
        $ledgerA = Ledger::query()->firstOrFail();

        $b = $this->user('admin', Organization::query()->create(['name' => 'Andere Schule']));
        $this->assertSame(0, Ledger::query()->count());
        $this->assertSame(0, Invoice::query()->count());
        $this->actingAs($b)->get("/rechnungskontrolle/{$ledgerA->id}")->assertNotFound();
        $this->actingAs($b)->getJson("/api/v1/ledgers/{$ledgerA->id}")->assertNotFound();
        $this->actingAs($b)->getJson('/api/v1/ledgers')->assertOk()->assertJsonCount(0, 'data');

        Tenant::set($a->organization_id);
        $this->assertSame(1, Ledger::query()->count());
    }

    public function test_ohne_kontext_keine_daten(): void
    {
        Tenant::set(null);
        $this->expectException(\RuntimeException::class);
        Ledger::query()->count();
    }
}
