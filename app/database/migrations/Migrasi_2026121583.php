<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Satima: Nomor Item Arsip surat masuk kini otomatis berurutan per kode klasifikasi dalam tahun tanggal surat
 * (0001, 0002, ...). Migrasi ini mengisi surat lama yang nomornya masih kosong, melanjutkan nomor terbesar
 * yang sudah ada di kelompok yang sama. Nomor yang sudah diisi tidak diubah.
 */
return new class () extends Migration {
    use Migrator;

    public function up(): void
    {
        if (! Schema::hasColumn('surat_masuk', 'nomor_item_arsip')) {
            return;
        }

        $surat = DB::table('surat_masuk')
            ->select('id', 'config_id', 'kode_surat', 'tanggal_surat', 'nomor_item_arsip')
            ->orderBy('tanggal_surat')->orderBy('nomor_urut')->orderBy('id')
            ->get();

        $terbesar = [];

        foreach ($surat as $item) {
            $kunci = $item->config_id . '|' . $item->kode_surat . '|' . substr((string) $item->tanggal_surat, 0, 4);
            if (ctype_digit((string) $item->nomor_item_arsip)) {
                $terbesar[$kunci] = max($terbesar[$kunci] ?? 0, (int) $item->nomor_item_arsip);
            }
        }

        foreach ($surat as $item) {
            if (trim((string) $item->nomor_item_arsip) !== '') {
                continue;
            }
            $kunci            = $item->config_id . '|' . $item->kode_surat . '|' . substr((string) $item->tanggal_surat, 0, 4);
            $terbesar[$kunci] = ($terbesar[$kunci] ?? 0) + 1;

            DB::table('surat_masuk')->where('id', $item->id)
                ->update(['nomor_item_arsip' => str_pad((string) $terbesar[$kunci], 4, '0', STR_PAD_LEFT)]);
        }
    }
};
