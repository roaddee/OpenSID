<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: absen aplikasi dengan selfie + cek keaktifan wajah.
 *
 * Kolom foto, menu Absen Aplikasi, dan setelan Wajib Selfie Absen Aplikasi dibuat oleh migrasi Modules/SuratTte,
 * yang dijalankan Migrasi_module setiap kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik
 * (2026121281), sehingga situs yang sudah berada di 2026121188 menjalankan migrasi lagi.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
