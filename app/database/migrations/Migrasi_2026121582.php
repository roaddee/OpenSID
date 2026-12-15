<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Satima: isian arsip pada Buku Agenda Surat Masuk, untuk laporan "Daftar Berkas dan Isi Berkas".
 *
 * Semua kolom boleh NULL supaya surat masuk lama tetap sah (database lama berjalan dalam mode ketat).
 */
return new class () extends Migration {
    use Migrator;

    private const KOLOM = [
        'nomor_item_arsip'       => ['string', 16],
        'uraian_informasi_arsip' => ['text', null],
        'tingkat_perkembangan'   => ['string', 10],
        'jumlah_lembar'          => ['string', 4],
        'kategori_arsip'         => ['string', 10],
        'keterangan_arsip'       => ['string', 10],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('surat_masuk')) {
            return;
        }

        $sebelum = 'nomor_surat';

        foreach (self::KOLOM as $nama => [$tipe, $panjang]) {
            if (! Schema::hasColumn('surat_masuk', $nama)) {
                Schema::table('surat_masuk', static function (Blueprint $table) use ($nama, $tipe, $panjang, $sebelum): void {
                    $kolom = $tipe === 'text' ? $table->text($nama) : $table->string($nama, $panjang);
                    $kolom->nullable()->default(null)->after($sebelum);
                });
            }
            $sebelum = $nama;
        }

        cache()->flush();
    }
};
