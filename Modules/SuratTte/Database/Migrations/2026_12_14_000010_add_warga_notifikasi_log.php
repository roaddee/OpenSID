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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Database\Seeders\SuratTteSeeder;

/*
 * Notifikasi WhatsApp untuk warga (Layanan Mandiri lewat browser): riwayat pengiriman mencatat penduduk penerima,
 * plus setelan "Kirim WhatsApp ke Warga" dan "WA Warga Hanya untuk yang Tanpa Aplikasi".
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (Schema::hasTable('satima_notifikasi_log') && ! Schema::hasColumn('satima_notifikasi_log', 'id_pend')) {
                Schema::table('satima_notifikasi_log', static function (Blueprint $table): void {
                    $table->integer('id_pend')->nullable()->after('user_id')->comment('tweb_penduduk.id (penerima warga)');
                    $table->index(['tujuan', 'judul'], 'satima_nl_tujuan_judul');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte kolom id_pend notifikasi gagal: ' . $th->getMessage());
        }

        try {
            (new SuratTteSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte seeder (WA warga) gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('satima_notifikasi_log', 'id_pend')) {
            Schema::table('satima_notifikasi_log', static function (Blueprint $table): void {
                $table->dropIndex('satima_nl_tujuan_judul');
                $table->dropColumn('id_pend');
            });
        }
    }
};
