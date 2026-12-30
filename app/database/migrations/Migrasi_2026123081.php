<?php

/*
 * File ini bagian dari OpenSID edisi Satima.
 *
 * Migrasi Satima: pulihkan pengaturan form_penduduk_luar yang hilang, kosong, atau rusak.
 * Migrasi_required 2709 menambah baris yang hilang, tetapi tidak memperbaiki nilai NULL/kosong/rusak.
 * Tanpa pengaturan ini form Pengaturan Surat berhenti dengan TypeError json_decode().
 */

use App\Models\SettingAplikasi;
use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        $bawaan = json_encode(SettingAplikasi::FORM_PENDUDUK_LUAR, JSON_THROW_ON_ERROR);

        // Semua desa (multi desa ikut); nilai yang sah tidak disentuh.
        foreach (DB::table('config')->pluck('id') as $configId) {
            $baris = DB::table('setting_aplikasi')->where('config_id', $configId)->where('key', 'form_penduduk_luar');
            $lama  = (clone $baris)->first();

            if ($lama === null) {
                DB::table('setting_aplikasi')->insert([
                    'config_id'  => $configId,
                    'judul'      => 'Form penduduk luar [desa]',
                    'key'        => 'form_penduduk_luar',
                    'value'      => $bawaan,
                    'keterangan' => 'Form ini akan tampil jika surat dipilih menggunakan penduduk luar [desa]',
                    'jenis'      => 'input-text',
                    'kategori'   => 'form_surat',
                ]);

                continue;
            }

            $form = json_decode((string) $lama->value, true);

            if (! is_array($form) || $form === []) {
                $baris->update(['value' => $bawaan]);

                continue;
            }

            // Isi seeder lama (belum lewat Migrasi_2024080171): lengkapi isian form LENGKAP.
            if (($form[3]['input'] ?? null) === 'nama,no_ktp,tempat_lahir,tanggal_lahir,alamat,agama,pekerjaan,warga_negara') {
                $form[3]['input'] = SettingAplikasi::FORM_PENDUDUK_LUAR[3]['input'];
                $baris->update(['value' => json_encode($form, JSON_THROW_ON_ERROR)]);
            }
        }

        // Pengaturan di-cache tanpa batas waktu
        cache()->flush();
    }
};
