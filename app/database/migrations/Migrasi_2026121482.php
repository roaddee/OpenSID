<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: notifikasi WhatsApp untuk warga Layanan Mandiri.
 *
 * Kolom dan setelannya dibuat oleh migrasi Modules/SuratTte (2026_12_14_000010), yang dijalankan Migrasi_module
 * setiap kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026121482).
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
