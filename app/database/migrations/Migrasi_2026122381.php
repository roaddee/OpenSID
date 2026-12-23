<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: alur surat dipilih sekali per desa (standar OpenSID, atau verifikasi kepala dusun + e-Surat).
 *
 * Pekerjaannya ada di seeder modul (AlurDesa::selaraskan), yang dijalankan Migrasi_module pada setiap migrasi.
 * Migrasi ini hanya menaikkan VERSI_DATABASE. Desa di Bali yang alur e-Surat-nya aktif tetap memakainya dan terkunci.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        cache()->flush();
    }
};
