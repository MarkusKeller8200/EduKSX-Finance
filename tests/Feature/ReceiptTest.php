<?php

namespace Tests\Feature;

use App\Finance\Excel\LedgerExporter;
use App\Finance\ImportService;
use App\Finance\ReceiptService;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\User;
use App\Support\Tenant;
use App\Workbook\XlsxWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private Ledger $ledger;

    private LedgerAccount $nord;

    private LedgerAccount $sued;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('editor');
        app(ImportService::class)->import($this->fixture('abrechnung-beispiel.xlsx'), 'Abrechnung_2026.xlsx');
        $this->ledger = Ledger::query()->firstOrFail();
        $accounts = LedgerAccount::query()->where('ledger_id', $this->ledger->id)->with(['costCenter', 'account'])->get();
        $this->nord = $accounts->firstOrFail(fn ($a) => $a->sheetName() === '2130.3104');
        $this->sued = $accounts->firstOrFail(fn ($a) => $a->sheetName() === '2230.3104');
    }

    private function pdf(string $content = 'Rechnung 1'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf-');
        file_put_contents($path, "%PDF-1.4\n% {$content}\n%%EOF\n");

        return new UploadedFile($path, 'scan 0815.pdf', 'application/pdf', null, true);
    }

    public function test_rechnung_mit_pdf_erfassen_oeffnen_und_im_export_verlinken(): void
    {
        $this->actingAs($this->editor)->post("/rechnungskontrolle/{$this->ledger->id}/rechnungen", [
            'ledger_account_id' => $this->nord->id, 'invoiced_on' => '2026-08-25', 'supplier' => 'LMVZ',
            'product' => 'Lehrmittel: Klasse 1a/1b', 'amount' => '78.90', 'receipt' => $this->pdf(),
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::query()->where('supplier', 'LMVZ')->with('receipt')->firstOrFail();
        $receipt = $invoice->receipt;
        $this->assertNotNull($receipt);
        $this->assertSame('2026-08-25_LMVZ_Lehrmittel- Klasse 1a-1b.pdf', $receipt->file_name);
        $this->assertSame($receipt->file_name, $invoice->receipt_name);
        Storage::disk('local')->assertExists($receipt->storage_path);
        $this->assertStringStartsWith('finance/belege/'.$this->organization->id.'/2026/', $receipt->storage_path);

        Tenant::set(null);
        $this->actingAs($this->editor)->get("/belege/{$receipt->id}")->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff');
        Tenant::set($this->organization->id);

        $file = (new LedgerExporter)->export($this->ledger);
        $links = XlsxWorkbook::open($file['path'])->sheet('2130.3104')->hyperlinks();
        $this->assertSame(route('receipts.show', $receipt), $links['K17']);
        $this->assertSame('https://example.org/belege/2026-02-03_lizenzen.pdf', $links['K14']);
    }

    public function test_aufgeteilte_rechnung_teilt_einen_beleg(): void
    {
        $this->actingAs($this->editor)->post("/rechnungskontrolle/{$this->ledger->id}/rechnungen", [
            'ledger_account_id' => $this->nord->id, 'supplier' => 'Anton', 'amount' => '825', 'receipt' => $this->pdf('Anton'),
            'split' => [['ledger_account_id' => $this->nord->id, 'weight' => 1], ['ledger_account_id' => $this->sued->id, 'weight' => 1]],
        ])->assertSessionHasNoErrors();
        $parts = Invoice::query()->where('supplier', 'Anton')->get();
        $this->assertCount(2, $parts);
        $this->assertCount(1, $parts->pluck('receipt_id')->unique());
        $this->assertSame(1, Receipt::query()->count());

        // Beleg bleibt, solange noch eine Rechnung darauf verweist
        $this->actingAs($this->editor)->delete("/rechnungen/{$parts[0]->id}", ['lock_version' => $parts[0]->lock_version]);
        $this->assertSame(1, Receipt::query()->count());
        $this->actingAs($this->editor)->delete("/rechnungen/{$parts[1]->id}", ['lock_version' => $parts[1]->lock_version]);
        $this->assertSame(0, Receipt::query()->count());
    }

    public function test_beleg_ersetzen_und_entfernen(): void
    {
        $this->actingAs($this->editor)->post("/rechnungskontrolle/{$this->ledger->id}/rechnungen", [
            'ledger_account_id' => $this->nord->id, 'supplier' => 'Quizlet', 'receipt' => $this->pdf('alt'),
        ]);
        $invoice = Invoice::query()->where('supplier', 'Quizlet')->firstOrFail();
        $old = Receipt::query()->findOrFail($invoice->receipt_id);

        $this->actingAs($this->editor)->post("/rechnungen/{$invoice->id}", [
            '_method' => 'patch', 'supplier' => 'Quizlet', 'lock_version' => $invoice->lock_version, 'receipt' => $this->pdf('neu'),
        ])->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertNotSame($old->id, $invoice->receipt_id);
        $this->assertNull(Receipt::query()->find($old->id));
        Storage::disk('local')->assertMissing($old->storage_path);

        $this->actingAs($this->editor)->post("/rechnungen/{$invoice->id}", [
            '_method' => 'patch', 'supplier' => 'Quizlet', 'lock_version' => $invoice->lock_version, 'remove_receipt' => true,
        ])->assertSessionHasNoErrors();
        $this->assertNull($invoice->fresh()?->receipt_id);
        $this->assertSame(0, Receipt::query()->count());
    }

    public function test_nur_pdf_und_nur_eigene_organisation(): void
    {
        $fake = UploadedFile::fake()->createWithContent('rechnung.pdf', 'kein pdf');
        $this->actingAs($this->editor)->post("/rechnungskontrolle/{$this->ledger->id}/rechnungen", [
            'ledger_account_id' => $this->nord->id, 'supplier' => 'X', 'receipt' => $fake,
        ])->assertSessionHasErrors('receipt');
        $this->assertSame(0, Invoice::query()->where('supplier', 'X')->count());

        $receipt = app(ReceiptService::class)->store($this->pdf('fremd'), ['supplier' => 'Y']);
        $other = $this->user('admin', Organization::query()->create(['name' => 'Andere Schule']));
        Tenant::set(null);
        $this->actingAs($other)->get("/belege/{$receipt->id}")->assertNotFound();
    }
}
