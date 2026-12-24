<?php

namespace App\Finance;

use App\Models\Invoice;
use App\Models\Receipt;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Belege (PDF) ablegen und aufräumen. Ablage privat unter finance/belege/<Organisation>/<Jahr>/; Dateiname nach der
 * bisherigen Regel «JJJJ-MM-TT_Lieferant_Produkt.pdf». Gleiche Datei (Prüfsumme) wird nur einmal abgelegt – z. B.
 * für alle Teile einer aufgeteilten Rechnung.
 */
final class ReceiptService
{
    /**
     * @param  array<string, mixed>  $invoice  Felder der Rechnung für den Dateinamen (invoiced_on, supplier, product)
     */
    public function store(UploadedFile $file, array $invoice = []): Receipt
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw new InvalidArgumentException('Die Datei konnte nicht gelesen werden.');
        }
        $content = (string) file_get_contents($path);
        if (! str_starts_with($content, '%PDF-')) {
            throw new InvalidArgumentException('Der Beleg muss eine PDF-Datei sein.');
        }
        $sha = hash('sha256', $content);
        $existing = Receipt::query()->where('sha256', $sha)->first();
        if ($existing !== null) {
            return $existing;
        }
        $date = is_string($invoice['invoiced_on'] ?? null) ? $invoice['invoiced_on'] : now()->toDateString();
        $name = self::fileName($date, $invoice['supplier'] ?? null, $invoice['product'] ?? null, $file->getClientOriginalName());
        $target = trim((string) config('finance.receipts_path'), '/').'/'.Tenant::id().'/'.substr($date, 0, 4).'/'.Str::uuid7().'.pdf';
        Storage::disk((string) config('finance.disk'))->put($target, $content);

        return Receipt::query()->create([
            'file_name' => $name,
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'storage_path' => $target,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($content),
            'sha256' => $sha,
        ]);
    }

    /** Beleg löschen, wenn keine Rechnung mehr darauf verweist (Datei erst nach dem Commit, A6). */
    public function deleteIfUnused(?string $receiptId): void
    {
        if ($receiptId === null || Invoice::query()->where('receipt_id', $receiptId)->exists()) {
            return;
        }
        $receipt = Receipt::query()->find($receiptId);
        if ($receipt === null) {
            return;
        }
        $path = $receipt->storage_path;
        $receipt->delete();
        DB::afterCommit(fn () => Storage::disk((string) config('finance.disk'))->delete($path));
    }

    /** «2026-08-25_LMVZ_Lehrmittel Lange.pdf» – Zeichen, die Dateisysteme und SharePoint nicht erlauben, ersetzt. */
    public static function fileName(string $date, mixed $supplier, mixed $product, string $fallback): string
    {
        $parts = [substr($date, 0, 10)];
        foreach ([$supplier, $product] as $part) {
            if (is_string($part) && trim($part) !== '') {
                $parts[] = trim($part);
            }
        }
        if (count($parts) === 1) {
            $parts[] = pathinfo($fallback, PATHINFO_FILENAME);
        }
        $name = (string) preg_replace(['/[\\\\\/:*?"<>|#%~&{}]+/u', '/\s+/u', '/\.+$/'], ['-', ' ', ''], implode('_', $parts));

        return mb_substr(trim($name), 0, 150).'.pdf';
    }
}
