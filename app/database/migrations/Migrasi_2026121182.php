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
 * kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026121182), sehingga situs
 * yang sudah berada di 2026121181 (M2) menjalankan migrasi lagi dan menu M3 (Daftar Surat TTE) serta isian
 * Nomor/Tanggal Pengantar pada format jalur e-Surat terpasang. Akhiran 82: migrasi Satima kedua di hari yang sama.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
