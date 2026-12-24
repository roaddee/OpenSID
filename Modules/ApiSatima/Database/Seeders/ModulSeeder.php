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

use App\Models\GrupAkses;
use App\Models\Modul;
use App\Traits\Migrator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Menu admin modul API. Slug dipertahankan sejak API masih di Modules/SuratTte supaya hak akses grup yang sudah diatur
 * desa tetap berlaku.
 */
class ModulSeeder extends Seeder
{
    use Migrator;

    /**
     * Menu induk bersama modul Satima lain. Bila sudah dibuat modul lain (mis. Surat TTE Kabupaten), tidak diubah.
     */
    public const SLUG_INDUK = 'surat-tte';

    public const SLUG_API = 'surat-tte-api';

    public const SLUG_ABSEN = 'surat-tte-absen';

    public const SLUG_INDUK_ABSEN = 'kehadiran';

    public function run(): void
    {
        Model::unguard();

        if (! Modul::where('slug', self::SLUG_INDUK)->exists()) {
            $this->createModul([
                'config_id' => identitas('id'),
                'modul'     => 'Layanan Satima',
                'slug'      => self::SLUG_INDUK,
                'url'       => '',
                'ikon'      => 'fa-certificate',
                'urut'      => 51,
                'level'     => 2,
                'parent'    => 0,
            ]);
        }

        $this->createModuls([
            [
                'modul'       => 'Perangkat API',
                'slug'        => self::SLUG_API,
                'url'         => 'surat_tte_api',
                'ikon'        => 'fa-mobile',
                'urut'        => 8,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
            [
                'modul'       => 'Absen Aplikasi',
                'slug'        => self::SLUG_ABSEN,
                'url'         => 'surat_tte_absen',
                'ikon'        => 'fa-camera',
                'urut'        => 6,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK_ABSEN,
            ],
        ]);

        // Grup yang punya akses Absen Aplikasi tetapi belum punya baris akses untuk induk Kehadiran diberi akses Baca ke
        // induknya, supaya menunya tampil di sidebar.
        if (self::pastikanAksesInduk(self::SLUG_ABSEN, self::SLUG_INDUK_ABSEN)) {
            cache()->flush(); // akses grup di-cache per grup (akses_grup_{id})
        }
    }

    public static function pastikanAksesInduk(string $slugAnak, string $slugInduk): bool
    {
        $anakId  = Modul::where('slug', $slugAnak)->value('id');
        $indukId = Modul::where('slug', $slugInduk)->value('id');
        if (! $anakId || ! $indukId) {
            return false;
        }

        $berubah = false;
        $grupIds = GrupAkses::where('id_modul', $anakId)->where('akses', '>', 0)->pluck('id_grup');

        foreach ($grupIds as $grupId) {
            if (GrupAkses::where(['id_grup' => $grupId, 'id_modul' => $indukId])->exists()) {
                continue;
            }

            GrupAkses::create([
                'config_id' => identitas('id'),
                'id_grup'   => $grupId,
                'id_modul'  => $indukId,
                'akses'     => GrupAkses::BACA,
            ]);
            $berubah = true;
        }

        return $berubah;
    }
}
