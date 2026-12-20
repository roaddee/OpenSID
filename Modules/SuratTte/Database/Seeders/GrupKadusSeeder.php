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

use App\Models\GrupAkses;
use App\Models\Modul;
use App\Models\UserGrup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Akses grup pengguna Kepala Dusun ke menu modul (antrean dan arsip kadus).
 *
 * Memakai grup sistem bawaan 2709 (slug `kepala-dusun`) yang dibatasi per dusun lewat
 * `user.batasi_wilayah` + `akses_wilayah`. Akses bawaan grup itu tidak diubah. Akses hanya ditambahkan
 * bila belum ada, sehingga perubahan hak akses oleh admin desa tidak ditimpa saat migrasi berulang.
 */
class GrupKadusSeeder extends Seeder
{
    public const SLUG_GRUP = 'kepala-dusun';

    /**
     * Menu modul untuk kadus: slug => tingkat akses (antrean & register: M2, arsip ber-TTE: M4).
     *
     * @var array<string, int>
     */
    public const MENU_KADUS = [
        ModulSeeder::SLUG_KADUS     => GrupAkses::UBAH,
        ModulSeeder::SLUG_PENGANTAR => GrupAkses::BACA,
        ModulSeeder::SLUG_ARSIP     => GrupAkses::BACA,
        // Pendaftaran Layanan Mandiri lewat WA: kadus menyetujui/menolak pendaftar dusunnya.
        ModulSeeder::SLUG_DAFTAR_WA => GrupAkses::UBAH,
    ];

    public function run(): void
    {
        Model::unguard();

        $grupId = UserGrup::getGrupId(self::SLUG_GRUP);
        if (! $grupId) {
            log_message('error', 'Modul SuratTte: grup pengguna ' . self::SLUG_GRUP . ' tidak ditemukan, akses kadus tidak dipasang.');

            return;
        }

        $menu = [ModulSeeder::SLUG_INDUK => GrupAkses::BACA] + self::MENU_KADUS;

        foreach ($menu as $slug => $akses) {
            $modulId = Modul::where('slug', $slug)->value('id');
            if (! $modulId || GrupAkses::where(['id_grup' => $grupId, 'id_modul' => $modulId])->exists()) {
                continue;
            }

            GrupAkses::create([
                'config_id' => identitas('id'),
                'id_grup'   => $grupId,
                'id_modul'  => $modulId,
                'akses'     => $akses,
            ]);
        }
    }
}
