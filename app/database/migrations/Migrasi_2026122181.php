<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

/*
 * Satima: Cloudflare Turnstile di form masuk & lupa sandi admin (captcha gambar 6 huruf jadi cadangan otomatis).
 * Tiga setelan di Pengaturan Aplikasi > Sistem. Nilai yang sudah ada tidak ditimpa (createSetting = upsert tanpa value).
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        $this->createSettings(App\Satima\Turnstile\Setelan::daftar());

        cache()->flush();
    }
};
