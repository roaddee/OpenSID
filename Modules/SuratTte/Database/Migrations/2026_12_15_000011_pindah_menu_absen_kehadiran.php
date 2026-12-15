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
use Modules\SuratTte\Database\Seeders\SuratTteSeeder;

/*
 * Menu "Absen Aplikasi" dipindah dari Surat TTE Kabupaten ke menu bawaan Kehadiran. Seeder idempoten: UpsertModul
 * memperbarui parent menu yang sudah ada, GrupAdminSeeder memberi akses induk Kehadiran bila belum ada.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            (new SuratTteSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte pindah menu absen gagal: ' . $th->getMessage());
        }

        cache()->flush();
    }

    public function down(): void
    {
    }
};
