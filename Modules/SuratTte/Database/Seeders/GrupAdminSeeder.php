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
use Illuminate\Database\Seeder;

/**
 * Menu modul yang ditambahkan belakangan hanya otomatis diberikan ke grup bawaan Administrator dan Operator
 * (UpsertModul). Grup lain yang sudah mengelola Surat TTE (punya akses Ubah ke Daftar Surat TTE, mis. grup admin
 * buatan desa) diberi menu admin yang belum dimilikinya dengan tingkat akses yang sama. Akses yang sudah ada
 * tidak diubah.
 */
class GrupAdminSeeder extends Seeder
{
    /**
     * Menu admin yang mengikuti akses Daftar Surat TTE.
     */
    public const MENU_ADMIN = [
        ModulSeeder::SLUG_ARSIP,
        ModulSeeder::SLUG_API,
        ModulSeeder::SLUG_ABSEN,
        ModulSeeder::SLUG_NOTIFIKASI,
        ModulSeeder::SLUG_DAFTAR_WA,
    ];

    public function run(): void
    {
        $daftarId = Modul::where('slug', ModulSeeder::SLUG_DAFTAR)->value('id');
        if (! $daftarId) {
            return;
        }

        $grupAdmin = GrupAkses::where('id_modul', $daftarId)->where('akses', '>=', GrupAkses::UBAH)->pluck('akses', 'id_grup');
        $berubah   = false;

        foreach (self::MENU_ADMIN as $slug) {
            $modulId = Modul::where('slug', $slug)->value('id');
            if (! $modulId) {
                continue;
            }

            foreach ($grupAdmin as $grupId => $akses) {
                if (GrupAkses::where(['id_grup' => $grupId, 'id_modul' => $modulId])->exists()) {
                    continue;
                }

                GrupAkses::create([
                    'config_id' => identitas('id'),
                    'id_grup'   => $grupId,
                    'id_modul'  => $modulId,
                    'akses'     => $akses,
                ]);
                $berubah = true;
            }
        }

        // Absen Aplikasi ada di bawah menu bawaan Kehadiran: grup yang punya akses Absen Aplikasi tetapi belum punya
        // baris akses untuk induk Kehadiran diberi akses Baca ke induknya, supaya menunya tampil di sidebar.
        $berubah = $this->pastikanAksesInduk(ModulSeeder::SLUG_ABSEN, ModulSeeder::SLUG_INDUK_ABSEN) || $berubah;

        if ($berubah) {
            cache()->flush(); // akses grup di-cache per grup (akses_grup_{id})
        }
    }

    private function pastikanAksesInduk(string $slugAnak, string $slugInduk): bool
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
