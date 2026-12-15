<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Chromium untuk mencetak katalog PDF
    |--------------------------------------------------------------------------
    |
    | Katalog PDF dicetak oleh Chrome/Chromium headless. Isi KATALOG_CHROMIUM_BINARY
    | dengan path lengkap atau nama perintahnya; bila kosong, kandidat di bawah dicari
    | berurutan (PATH dulu, lalu lokasi instalasi umum di Windows).
    |
    */

    'binary' => env('KATALOG_CHROMIUM_BINARY'),

    'candidates' => [
        'chromium',
        'chromium-browser',
        'google-chrome',
        'google-chrome-stable',
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    ],

    /** Batas waktu mencetak satu katalog, dalam detik. */
    'timeout' => (int) env('KATALOG_CHROMIUM_TIMEOUT', 90),

    /** Zona waktu tanggal yang dicetak di dokumen (nota pesanan); aplikasi menyimpan waktu dalam UTC. */
    'timezone' => env('KATALOG_TIMEZONE', 'Asia/Jakarta'),

    /** Jumlah produk per halaman produk (2 kolom × 3 baris). */
    'per_page' => 6,

    /*
    |--------------------------------------------------------------------------
    | Data perusahaan di katalog
    |--------------------------------------------------------------------------
    |
    | Sama dengan src/lib/company.ts di frontend (sumber: kencanaindonesia.co.id).
    |
    */

    'company' => [
        'brand' => 'KENCANA',
        'tagline' => 'Ahlinya Baja Ringan',
        'name' => 'PT Kencana Maju Bersama',
        'since' => 1991,
        'address' => 'Jl. Bubutan No. 127–135, Surabaya',
        'whatsapp' => '0857-5585-8155',
        'website' => 'kencanaindonesia.co.id',
        'instagram' => '@kencana.bajaringan',
    ],

];
