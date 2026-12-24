<?php

namespace Tests\Feature;

use App\Finance\ImportService;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class WebTest extends TestCase
{
    use RefreshDatabase;

    private function setUpData(string $role = 'admin'): User
    {
        $user = $this->user($role);
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        app(ImportService::class)->import($this->fixture('budget-beispiel.xlsx'), 'Budget_2027.xlsx');

        return $user;
    }

    public function test_anmeldung(): void
    {
        $user = $this->user('reader');
        $this->get('/')->assertRedirect('/anmelden');
        $this->get('/anmelden')->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/login'));
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch'])->assertSessionHasErrors('email');
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'geheimes-passwort-123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/abmelden')->assertRedirect('/anmelden');
    }

    public function test_seiten(): void
    {
        $user = $this->setUpData();
        $ledger = Ledger::query()->firstOrFail();
        $account = LedgerAccount::query()->firstOrFail();
        $budget = Budget::query()->firstOrFail();
        $acc = Account::query()->where('code', '3113.00')->firstOrFail();
        Tenant::set(null);   // wie im Betrieb: Kontext nur aus der Anmeldung
        $this->actingAs($user)->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->component('dashboard')->has('ledgers', 1)->has('budgets', 1));
        $this->actingAs($user)->get("/rechnungskontrolle/{$ledger->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('ledgers/show')->has('summary.groups', 3)->where('summary.totals.budget_cents', 5550000));
        $this->actingAs($user)->get("/rechnungskontrolle/{$ledger->id}/konten/{$account->id}")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('ledger-accounts/show'));
        $budget = Budget::query()->firstOrFail();
        $this->actingAs($user)->get("/budget/{$budget->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('budgets/show')->has('overview.accounts', 2));
        $acc = Account::query()->where('code', '3113.00')->firstOrFail();
        $this->actingAs($user)->get("/budget/{$budget->id}/konten/{$acc->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('budgets/account')->has('positions', 4));
        $this->actingAs($user)->get('/import')->assertOk();
        $this->actingAs($user)->get('/einstellungen')->assertOk();
    }

    public function test_rechnung_erfassen_aendern_aufteilen_loeschen(): void
    {
        $user = $this->setUpData('editor');
        $ledger = Ledger::query()->firstOrFail();
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get();
        $nord = $accounts->firstOrFail(fn ($a) => $a->sheetName() === '2130.3104');
        $sued = $accounts->firstOrFail(fn ($a) => $a->sheetName() === '2230.3104');

        $this->actingAs($user)->post("/rechnungskontrolle/{$ledger->id}/rechnungen", [
            'ledger_account_id' => $nord->id, 'invoiced_on' => '2026-11-30', 'supplier' => 'Neu AG', 'amount' => "1'234.50", 'is_credit_card' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $invoice = Invoice::query()->where('supplier', 'Neu AG')->firstOrFail();
        $this->assertSame(123450, $invoice->amount_cents);
        $this->assertTrue($invoice->is_credit_card);

        $this->actingAs($user)->patch("/rechnungen/{$invoice->id}", ['supplier' => 'Neu AG', 'amount' => '100', 'lock_version' => $invoice->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(10000, $invoice->fresh()?->amount_cents);
        // veralteter Stand → Konflikt
        $this->actingAs($user)->patch("/rechnungen/{$invoice->id}", ['supplier' => 'X', 'lock_version' => 0])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('Neu AG', $invoice->fresh()?->supplier);

        $this->actingAs($user)->post("/rechnungskontrolle/{$ledger->id}/rechnungen", [
            'ledger_account_id' => $nord->id, 'supplier' => 'Geteilt GmbH', 'amount' => '825.00',
            'split' => [['ledger_account_id' => $nord->id, 'weight' => 1], ['ledger_account_id' => $sued->id, 'weight' => 1]],
        ])->assertSessionHasNoErrors();
        $parts = Invoice::query()->where('supplier', 'Geteilt GmbH')->get();
        $this->assertSame([41250, 41250], $parts->pluck('amount_cents')->all());
        $this->assertSame(1, $parts->pluck('split_group_id')->unique()->count());

        $this->actingAs($user)->delete("/rechnungen/{$invoice->id}", ['lock_version' => $invoice->fresh()?->lock_version])->assertRedirect();
        $this->assertNull(Invoice::query()->find($invoice->id));
        $this->assertGreaterThan(0, DB::table('data_changes')->where('subject_type', 'invoices')->where('action', 'deleted')->count());
    }

    public function test_leserecht_darf_nicht_schreiben_und_nicht_importieren(): void
    {
        $user = $this->setUpData('reader');
        $ledger = Ledger::query()->firstOrFail();
        $account = LedgerAccount::query()->firstOrFail();
        $this->actingAs($user)->post("/rechnungskontrolle/{$ledger->id}/rechnungen", ['ledger_account_id' => $account->id, 'supplier' => 'X'])->assertForbidden();
        $this->actingAs($user)->get('/import')->assertForbidden();
        $this->actingAs($user)->get("/rechnungskontrolle/{$ledger->id}/export")->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_import_ueber_die_oberflaeche(): void
    {
        $user = $this->user('admin');
        $file = new UploadedFile($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx', null, null, true);
        $this->actingAs($user)->post('/import', ['file' => $file])->assertSessionHasNoErrors()->assertSessionHas('import');
        $this->assertSame(1, Ledger::query()->count());
        $bad = UploadedFile::fake()->create('liste.csv', 1);
        $this->actingAs($user)->post('/import', ['file' => $bad])->assertSessionHasErrors('file');
    }

    public function test_budget_export_herunterladen(): void
    {
        $user = $this->setUpData('reader');
        $budget = Budget::query()->firstOrFail();
        $response = $this->actingAs($user)->get("/budget/{$budget->id}/export")->assertOk();
        $this->assertStringContainsString('Budget_2027.xlsx', (string) $response->headers->get('content-disposition'));
    }
}
