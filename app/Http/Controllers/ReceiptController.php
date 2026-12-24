<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Beleg im Browser öffnen (nur angemeldet, nur eigene Organisation). */
final class ReceiptController extends Controller
{
    public function show(Receipt $receipt): StreamedResponse
    {
        $disk = Storage::disk((string) config('finance.disk'));
        abort_unless($disk->exists($receipt->storage_path), 404);

        return $disk->response($receipt->storage_path, $receipt->file_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }
}
