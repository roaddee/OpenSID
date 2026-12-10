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

/**
 * Isian "Dusun Lokasi Usaha" (Pilihan Referensi: dusun) pada surat keterangan usaha bawaan, supaya
 * permohonannya bisa diputus kepala dusun lokasi usaha (keputusan 6A). Hanya ditambahkan bila belum ada;
 * seeder berjalan pada setiap migrasi, jadi isian kembali bila pembaruan inti menimpa format surat sistem.
 */
class IsianSuratSeeder extends Seeder
{
    public const URL_SURAT_USAHA  = 'sistem-surat-keterangan-usaha';
    public const KODE_DUSUN_USAHA = '[form_dusun_lokasi_usaha]';

    public function run(): void
    {
        $format = FormatSurat::withoutGlobalScopes()
            ->where('config_id', identitas('id'))
            ->where('url_surat', self::URL_SURAT_USAHA)
            ->first();

        if (! $format) {
            return;
        }

        $kodeIsian = json_decode((string) $format->getRawOriginal('kode_isian'), true);
        $kodeIsian = is_array($kodeIsian) ? $kodeIsian : [];

        foreach ($kodeIsian as $isian) {
            if (($isian['kode'] ?? null) === self::KODE_DUSUN_USAHA) {
                return;
            }
        }

        $kodeIsian[] = [
            'tipe'         => 'select-otomatis',
            'kode'         => self::KODE_DUSUN_USAHA,
            'nama'         => 'Dusun Lokasi Usaha',
            'deskripsi'    => 'Pilih Dusun Lokasi Usaha',
            'atribut'      => '',
            'required'     => '1',
            'pilihan'      => null,
            'refrensi'     => 'tweb_wil_clusterdesa',
            'kolom'        => '',
            'label'        => '',
            'kaitkan_kode' => '',
        ];

        FormatSurat::withoutGlobalScopes()->where('id', $format->id)->update(['kode_isian' => json_encode($kodeIsian)]);
        cache()->flush();
    }
}
