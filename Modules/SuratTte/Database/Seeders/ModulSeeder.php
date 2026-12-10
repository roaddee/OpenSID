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

use App\Traits\Migrator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Menu admin modul Surat TTE. UpsertModul memberi akses bawaan ke Administrator (hapus) dan Operator (ubah).
 */
class ModulSeeder extends Seeder
{
    use Migrator;

    public const SLUG_INDUK = 'surat-tte';

    public function run(): void
    {
        Model::unguard();

        $this->createModul([
            'config_id' => identitas('id'),
            'modul'     => 'Surat TTE Kabupaten',
            'slug'      => self::SLUG_INDUK,
            'url'       => '',
            'ikon'      => 'fa-certificate',
            'urut'      => 51,
            'level'     => 2,
            'parent'    => 0,
        ]);

        $this->createModuls([
            [
                'modul'       => 'Format Surat TTE',
                'slug'        => 'surat-tte-format',
                'url'         => 'surat_tte_format',
                'ikon'        => 'fa-cog',
                'urut'        => 9,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
        ]);
    }
}
