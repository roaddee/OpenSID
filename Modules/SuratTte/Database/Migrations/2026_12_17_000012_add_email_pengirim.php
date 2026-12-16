<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul Surat TTE: alur surat ber-TTE lewat e-Surat kabupaten (pilot Desa Kekeran).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

use Illuminate\Database\Migrations\Migration;
use Modules\SuratTte\Database\Seeders\SettingSeeder;

/*
 * Setelan Alamat Pengirim Email untuk notifikasi (mis. pengirim terverifikasi Brevo).
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            (new SettingSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte setelan pengirim email gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
    }
};
