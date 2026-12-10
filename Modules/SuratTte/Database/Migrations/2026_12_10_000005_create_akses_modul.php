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


use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Modules\SuratTte\Database\Seeders\SuratTteSeeder;

/*
 * Menu, setelan, dan akses grup Kepala Dusun. Seeder idempoten (upsert), aman dijalankan berulang.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        try {
            (new SuratTteSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte seeder gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        $id = identitas('id');
        $this->deleteSetting(['config_id' => $id, 'kategori' => 'Surat TTE']);
        $this->deleteModul(['config_id' => $id, 'slug' => 'surat-tte']);
    }
};
