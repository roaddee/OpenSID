<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Satima (2709): modul Pelanggan (langganan layanan.opendesa.id) tidak dibawa edisi Satima 2709,
 * tetapi seeder inti 2709 tetap mendaftarkan menunya → klik menu berujung 404. Menu disembunyikan
 * (bukan dihapus) selama Modules/Pelanggan tidak terpasang, jadi bisa dihidupkan lagi bila perlu.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        if (is_dir(base_path('Modules/Pelanggan'))) {
            return;
        }

        // hidden = 2 (Modul::HIDDEN): sidebar menampilkan menu nonaktif kepada super admin, jadi yang
        // dipakai kolom hidden — sama seperti 2709 menyembunyikan kedua menu ini di mode demo.
        DB::table('setting_modul')
            ->whereIn('slug', ['layanan-pelanggan', 'pendaftaran-kerjasama'])
            ->update(['hidden' => 2]);

        cache()->flush();
    }
};
