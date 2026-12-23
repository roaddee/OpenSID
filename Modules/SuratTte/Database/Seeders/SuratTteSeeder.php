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


namespace Modules\SuratTte\Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Modules\SuratTte\Services\AlurDesa;

class SuratTteSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguard();

        $this->call(ModulSeeder::class);
        $this->call(SettingSeeder::class);
        $this->call(GrupKadusSeeder::class);
        $this->call(GrupAdminSeeder::class);
        // Paling akhir: menu, isian form, dan kunci mengikuti alur surat desa (standar / kepala dusun).
        AlurDesa::selaraskan();
    }
}
