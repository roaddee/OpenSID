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

use App\Models\FormatSurat;
use Illuminate\Database\Seeder;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Services\IsianFormat;

/**
 * Isian yang dipasang modul ke format surat:
 * - "Dusun Lokasi Usaha" pada surat keterangan usaha bawaan (keputusan 6A);
 * - "Nomor Pengantar" dan "Tanggal Pengantar" pada setiap format yang lewat e-Surat kabupaten.
 * Seeder berjalan pada setiap migrasi, jadi isian kembali bila pembaruan inti menimpa format surat sistem.
 */
class IsianSuratSeeder extends Seeder
{
    public const URL_SURAT_USAHA  = 'sistem-surat-keterangan-usaha';
    public const KODE_DUSUN_USAHA = IsianFormat::KODE_DUSUN_USAHA;

    public function run(): void
    {
        $sku = FormatSurat::withoutGlobalScopes()
            ->where('config_id', identitas('id'))
            ->where('url_surat', self::URL_SURAT_USAHA)
            ->value('id');

        if ($sku) {
            IsianFormat::pastikan((int) $sku, [IsianFormat::isianDusunUsaha()]);
        }

        SuratTteFormat::aktif()->pluck('format_surat_id')
            ->each(static fn ($id) => IsianFormat::pastikan((int) $id, IsianFormat::isianPengantar()));
    }
}
