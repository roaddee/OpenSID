<?php

/*
 *
 * File ini bagian dari:
 *
 * OpenSID
 *
 * Sistem informasi desa sumber terbuka untuk memajukan desa
 *
 * Aplikasi dan source code ini dirilis berdasarkan lisensi GPL V3
 *
 * Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 *
 * Dengan ini diberikan izin, secara gratis, kepada siapa pun yang mendapatkan salinan
 * dari perangkat lunak ini dan file dokumentasi terkait ("Aplikasi Ini"), untuk diperlakukan
 * tanpa batasan, termasuk hak untuk menggunakan, menyalin, mengubah dan/atau mendistribusikan,
 * asal tunduk pada syarat berikut:
 *
 * Pemberitahuan hak cipta di atas dan pemberitahuan izin ini harus disertakan dalam
 * setiap salinan atau bagian penting Aplikasi Ini. Barang siapa yang menghapus atau menghilangkan
 * pemberitahuan ini melanggar ketentuan lisensi Aplikasi Ini.
 *
 * PERANGKAT LUNAK INI DISEDIAKAN "SEBAGAIMANA ADANYA", TANPA JAMINAN APA PUN, BAIK TERSURAT MAUPUN
 * TERSIRAT. PENULIS ATAU PEMEGANG HAK CIPTA SAMA SEKALI TIDAK BERTANGGUNG JAWAB ATAS KLAIM, KERUSAKAN ATAU
 * KEWAJIBAN APAPUN ATAS PENGGUNAAN ATAU LAINNYA TERKAIT APLIKASI INI.
 *
 * @package   OpenSID
 * @author    Tim Pengembang OpenDesa
 * @copyright Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * @copyright Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 *
 */

namespace Modules\Anjungan\Database\Seeders;

use App\Traits\Migrator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Satima (2709): menu admin Anjungan. Di 2607 menu ini dibuat oleh seeder inti (induk id 312);
 * di 2709 inti tidak lagi membuatnya, jadi modul Anjungan Satima mendaftarkannya sendiri.
 * Idempoten (UpsertModul): situs yang naik dari 2607 hanya diperbarui, tidak digandakan.
 */
class ModulSeeder extends Seeder
{
    use Migrator;

    public function run()
    {
        Model::unguard();

        $this->createModul([
            'config_id' => identitas('id'),
            'modul'     => 'Anjungan',
            'slug'      => 'anjungan',
            'url'       => '',
            'ikon'      => 'fa-desktop',
            'level'     => 2,
            'parent'    => 0,
        ]);

        $this->createModuls([
            [
                'modul'       => 'Daftar Anjungan',
                'slug'        => 'daftar-anjungan',
                'url'         => 'anjungan',
                'ikon'        => 'fa-list',
                'level'       => 2,
                'parent_slug' => 'anjungan',
            ],
            [
                'modul'       => 'Menu',
                'slug'        => 'anjungan-menu',
                'url'         => 'anjungan_menu',
                'ikon'        => 'fa-bars',
                'level'       => 2,
                'parent_slug' => 'anjungan',
            ],
            [
                'modul'       => 'Pengaturan',
                'slug'        => 'pengaturan-anjungan',
                'url'         => 'anjungan_pengaturan',
                'ikon'        => 'fa-gear',
                'level'       => 2,
                'parent_slug' => 'anjungan',
            ],
        ]);
    }
}
