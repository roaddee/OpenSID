<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Satima: database lama (mis. Kekeran, hasil pembaruan berantai dari versi lama) masih menyimpan kolom
 * log_notifikasi_mandiri.token/device sebagai NOT NULL tanpa nilai bawaan, sedangkan instalasi baru 2709
 * membuatnya NULL. Inti (MY_Controller::kirim_notifikasi_penduduk, mis. saat admin membuka Periksa permohonan)
 * menyimpan notifikasi tanpa token, sehingga di MySQL mode ketat gagal dengan galat 1364 dan admin terlempar
 * ke halaman awal. Migrasi ini menyamakan kolom tersebut dengan skema 2709 (boleh NULL).
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        if (! Schema::hasTable('log_notifikasi_mandiri')) {
            return;
        }

        $kolom = DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'log_notifikasi_mandiri')
            ->whereIn('column_name', ['token', 'device'])
            ->where('is_nullable', 'NO')
            ->pluck('column_name');

        foreach ($kolom as $nama) {
            DB::statement("ALTER TABLE `log_notifikasi_mandiri` MODIFY `{$nama}` LONGTEXT NULL DEFAULT NULL");
        }
    }
};
