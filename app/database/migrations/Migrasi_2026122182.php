<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: setelan Alamat Pengirim Email (Brevo).
 *
 * Setelannya dibuat oleh migrasi Modules/SuratTte, yang dijalankan
 * Migrasi_module setiap kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026122182),
 * sehingga situs yang sudah berada di 2026122181 menjalankan migrasi lagi.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
