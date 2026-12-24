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

use App\Enums\StatusEnum;
use App\Traits\Migrator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Setelan modul API. createSetting() hanya memperbarui metadata; nilai yang sudah diatur desa tidak ditimpa.
 */
class SettingSeeder extends Seeder
{
    use Migrator;

    public const WAJIB_SELFIE = 'satima_kehadiran_wajib_selfie';

    public function run(): void
    {
        Model::unguard();

        $this->createSettings([
            [
                'judul'      => 'Wajib Selfie Absen Aplikasi',
                'key'        => self::WAJIB_SELFIE,
                'value'      => StatusEnum::YA,
                'keterangan' => 'Bila Ya, absen masuk/keluar lewat aplikasi Android Satima wajib menyertakan foto selfie yang lolos cek keaktifan wajah (senyum/menoleh). Foto dapat dilihat di menu Absen Aplikasi.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => 'Kehadiran',
            ],
        ]);
    }
}
