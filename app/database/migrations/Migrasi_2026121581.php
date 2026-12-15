<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: menu Absen Aplikasi pindah ke menu Kehadiran.
 *
 * Pemindahan dilakukan migrasi Modules/SuratTte (2026_12_15_000011), yang dijalankan Migrasi_module setiap kali
 * migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026121581).
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
