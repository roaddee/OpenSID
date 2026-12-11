<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: modul Surat TTE (alur surat ber-TTE lewat e-Surat kabupaten, M2).
 *
 * Tabel, menu, dan setelan dibuat oleh migrasi Modules/SuratTte, yang dijalankan Migrasi_module setiap
 * kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026121181), sehingga situs
 * yang sudah berada di 2026121081 (M1) menjalankan migrasi lagi dan menu M2 (Antrean Kepala Dusun, Register
 * Pengantar Kadus), akses grup, serta isian Dusun Lokasi Usaha terpasang.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
