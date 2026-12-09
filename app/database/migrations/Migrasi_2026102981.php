<?php

/*
 * File ini bagian dari OpenSID edisi Satima.
 *
 * Migrasi Satima: gambar tengah QR surat (logo desa / gambar sendiri / tanpa gambar).
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;

// Satima (2709): format migrasi 2709 (objek anonim); format kelas bernama 2607 ditolak runner.
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        // '' = logo desa (bawaan), '-' = tanpa gambar, lainnya = nama berkas di LOKASI_MEDIA.
        // Kategori hidden: diatur dari tab "QR Code" di Pengaturan Surat, bukan daftar pengaturan umum.
        $this->createSetting([
            'judul'      => 'Gambar QR Code Surat',
            'key'        => 'satima_qr_gambar',
            'value'      => '',
            'keterangan' => 'Gambar di tengah QR code surat: kosong = logo desa, "-" = tanpa gambar, atau nama berkas gambar sendiri.',
            'jenis'      => 'text',
            'option'     => null,
            'attribute'  => null,
            'kategori'   => 'hidden',
        ]);
    }
};
