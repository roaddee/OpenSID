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
 * Absen aplikasi dengan selfie + cek keaktifan wajah (dilakukan di aplikasi Android dengan ML Kit): kolom foto dan
 * hasil cek keaktifan di satima_kehadiran_lokasi, menu Absen Aplikasi, dan setelan Wajib Selfie Absen Aplikasi.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (Schema::hasTable('satima_kehadiran_lokasi') && ! Schema::hasColumn('satima_kehadiran_lokasi', 'foto')) {
                Schema::table('satima_kehadiran_lokasi', static function (Blueprint $table): void {
                    $table->string('foto', 150)->nullable()->after('jarak')->comment('berkas di storage/app/satima/selfie');
                    $table->boolean('keaktifan_lolos')->nullable()->after('foto');
                    $table->string('keaktifan_langkah', 100)->nullable()->after('keaktifan_lolos');
                    $table->integer('keaktifan_durasi_ms')->nullable()->after('keaktifan_langkah');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte kolom selfie gagal: ' . $th->getMessage());
        }

        try {
            (new SuratTteSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte seeder (absen aplikasi) gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('satima_kehadiran_lokasi', 'foto')) {
            Schema::table('satima_kehadiran_lokasi', static function (Blueprint $table): void {
                $table->dropColumn(['foto', 'keaktifan_lolos', 'keaktifan_langkah', 'keaktifan_durasi_ms']);
            });
        }
    }
};
