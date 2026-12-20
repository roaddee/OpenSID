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

    public const SLUG_INDUK      = 'surat-tte';
    public const SLUG_DAFTAR     = 'surat-tte-daftar';
    public const SLUG_KADUS      = 'surat-tte-kadus';
    public const SLUG_PENGANTAR  = 'surat-tte-pengantar';
    public const SLUG_FORMAT     = 'surat-tte-format';
    public const SLUG_ARSIP      = 'surat-tte-arsip';
    public const SLUG_API        = 'surat-tte-api';
    public const SLUG_ABSEN      = 'surat-tte-absen';
    public const SLUG_NOTIFIKASI = 'surat-tte-notifikasi';
    public const SLUG_DAFTAR_WA  = 'surat-tte-daftar-wa';

    /**
     * Absen Aplikasi berada di menu bawaan Kehadiran (bukan di Surat TTE Kabupaten).
     */
    public const SLUG_INDUK_ABSEN = 'kehadiran';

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
                'modul'       => 'Daftar Surat TTE',
                'slug'        => self::SLUG_DAFTAR,
                'url'         => 'surat_tte',
                'ikon'        => 'fa-file-pdf-o',
                'urut'        => 3,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
            [
                'modul'       => 'Antrean Kepala Dusun',
                'slug'        => self::SLUG_KADUS,
                'url'         => 'surat_tte_kadus',
                'ikon'        => 'fa-check-square-o',
                'urut'        => 1,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
            [
                'modul'       => 'Register Pengantar Kadus',
                'slug'        => self::SLUG_PENGANTAR,
                'url'         => 'surat_tte_pengantar',
                'ikon'        => 'fa-list-ol',
                'urut'        => 2,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
            [
                'modul'       => 'Arsip Surat TTE',
                'slug'        => self::SLUG_ARSIP,
                'url'         => 'surat_tte_arsip',
                'ikon'        => 'fa-archive',
                'urut'        => 4,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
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
            [
                'modul'       => 'Notifikasi WA & Email',
                'slug'        => self::SLUG_NOTIFIKASI,
                'url'         => 'surat_tte_notifikasi',
                'ikon'        => 'fa-whatsapp',
                'urut'        => 10,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
            [
                'modul'       => 'Pendaftaran Mandiri WA',
                'slug'        => self::SLUG_DAFTAR_WA,
                'url'         => 'surat_tte_daftar_wa',
                'ikon'        => 'fa-user-plus',
                'urut'        => 11,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
            [
                'modul'       => 'Format Surat TTE',
                'slug'        => self::SLUG_FORMAT,
                'url'         => 'surat_tte_format',
                'ikon'        => 'fa-cog',
                'urut'        => 9,
                'level'       => 2,
                'parent_slug' => self::SLUG_INDUK,
            ],
        ]);
    }
}
