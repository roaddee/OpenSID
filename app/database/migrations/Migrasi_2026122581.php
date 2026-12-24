<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: API aplikasi Android dipisah dari Modules/SuratTte menjadi Modules/ApiSatima.
 *
 * Tabel, menu, dan setelannya sama seperti sebelumnya dan dipastikan oleh migrasi Modules/ApiSatima, yang dijalankan
 * Migrasi_module setiap kali migrasi berjalan. Migrasi ini hanya ada supaya VERSI_DATABASE naik (2026122581), sehingga
 * situs yang sudah berada di 2026122382 menjalankan migrasi lagi.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
