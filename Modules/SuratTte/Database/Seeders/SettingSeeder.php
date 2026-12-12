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

use App\Enums\StatusEnum;
use App\Traits\Migrator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Setelan modul (kategori "Surat TTE", tampil lewat tombol pengaturan di halaman modul).
 * Kolom setting_aplikasi: judul maks 100 karakter, keterangan maks 200 karakter.
 * createSetting() hanya memperbarui metadata; nilai yang sudah diatur desa tidak ditimpa.
 */
class SettingSeeder extends Seeder
{
    use Migrator;

    public const KATEGORI = 'Surat TTE';

    public const WAJIB_SELFIE = 'satima_kehadiran_wajib_selfie';

    public function run(): void
    {
        Model::unguard();

        $this->createSettings([
            [
                'judul'      => 'Aktifkan Alur Surat TTE e-Surat Kabupaten',
                'key'        => 'satima_surat_tte_aktif',
                'value'      => StatusEnum::TIDAK,
                'keterangan' => 'Bila aktif, format yang ditandai di menu Format Surat TTE memakai nomor e-Surat kabupaten dan persetujuan kadus. Bila mati, semua surat berjalan seperti bawaan.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => self::KATEGORI,
            ],
            [
                'judul'      => 'Placeholder Nomor Surat',
                'key'        => 'satima_surat_tte_placeholder',
                'value'      => '........',
                'keterangan' => 'Teks pengganti nomor surat pada pratinjau draf sebelum nomor dari e-Surat diisi.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['class' => 'required', 'maxlength' => 100, 'placeholder' => '........']),
                'kategori'   => self::KATEGORI,
            ],
            [
                'judul'      => 'Ukuran Maksimal PDF ber-TTE (MB)',
                'key'        => 'satima_surat_tte_maks_mb',
                'value'      => 5,
                'keterangan' => 'Batas ukuran berkas PDF ber-TTE yang diunggah dari e-Surat kabupaten.',
                'jenis'      => 'input-number',
                'attribute'  => json_encode(['class' => 'required', 'min' => 1, 'max' => 50, 'step' => 1, 'placeholder' => '5']),
                'kategori'   => self::KATEGORI,
            ],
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
