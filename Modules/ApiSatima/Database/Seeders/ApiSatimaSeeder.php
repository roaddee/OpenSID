<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul API Satima: API /api/satima/v1 untuk aplikasi Android (Pintu Desa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Database\Seeders;

use Illuminate\Database\Seeder;

class ApiSatimaSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ModulSeeder::class);
        $this->call(SettingSeeder::class);
    }
}
