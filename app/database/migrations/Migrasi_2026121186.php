<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: modul Surat TTE (alur surat ber-TTE lewat e-Surat kabupaten, M3).
 *
 * Tabel, menu, dan setelan dibuat oleh migrasi Modules/SuratTte, yang dijalankan Migrasi_module setiap
 * kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026121186), sehingga situs
 * yang sudah berada di 2026121185 menjalankan migrasi lagi: tabel token API (personal_access_tokens, satima_api_perangkat) dan menu Perangkat API (M6).
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
