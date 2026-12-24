<?php

namespace Tests\Feature;

use App\Finance\ImportService;
use App\Models\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ohne_anmeldung_problem_json(): void
    {
        $this->getJson('/api/v1/ledgers')->assertStatus(401)->assertHeader('content-type', 'application/problem+json');
    }

    public function test_lesende_api(): void
    {
        $user = $this->user('reader');
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'a.xlsx');
        $ledger = Ledger::query()->firstOrFail();
        $this->actingAs($user)->getJson('/api/v1/ledgers')->assertOk()->assertJsonPath('data.0.year', 2026);
        $this->actingAs($user)->getJson("/api/v1/ledgers/{$ledger->id}")->assertOk()->assertJsonPath('data.totals.effective_cents', 165000);
        $this->actingAs($user)->getJson("/api/v1/ledgers/{$ledger->id}/invoices")->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/openapi.json')->assertOk()->assertJsonPath('info.x-eduksx-module', 'finance');
    }
}
