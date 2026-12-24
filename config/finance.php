<?php

return [
    /*
    | Commit des laufenden Images (Docker-Build), für «Quellcode» in der Fusszeile (AGPL-3.0 §13). Leer = Branch main.
    */
    'commit' => env('APP_COMMIT'),

    /*
    | Ablage der Original-Arbeitsmappen (Vorlagen für den Export) und der Exporte. Privat, nie öffentlich ausgeliefert.
    */
    'disk' => env('FINANCE_DISK', 'local'),
    'templates_path' => 'finance/vorlagen',

    'receipts_path' => 'finance/belege',

    /*
    | Grösste erlaubte PDF-Datei für Belege (Kilobyte).
    */
    'max_receipt_kb' => (int) env('FINANCE_MAX_RECEIPT_KB', 20480),

    /*
    | Grösste erlaubte Datei beim Import, Excel oder PDF (Kilobyte).
    */
    'max_upload_kb' => (int) env('FINANCE_MAX_UPLOAD_KB', 20480),

    /*
    | Kürzel, das bei neuen Rechnungen vorgeschlagen wird, wenn das Konto keines hat (leer = Initialen des Namens).
    */
    'default_initials' => env('FINANCE_DEFAULT_INITIALS'),
];
