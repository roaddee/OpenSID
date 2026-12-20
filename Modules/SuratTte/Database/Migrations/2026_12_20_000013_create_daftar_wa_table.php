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
 * Pendaftaran Layanan Mandiri lewat WhatsApp: tabel riwayat/antrean persetujuan, menu Pendaftaran Mandiri WA, dan
 * setelannya (aktif, nomor WA desa, kunci webhook).
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_daftar_wa')) {
                Schema::create('satima_daftar_wa', static function (Blueprint $table): void {
                    $table->increments('id')->comment('juga kode untuk balasan SETUJU/TOLAK');
                    $table->configId();
                    $table->string('nomor_wa', 20)->comment('nomor pengirim, format 62...');
                    $table->string('nik', 20)->nullable();
                    $table->integer('id_pend')->nullable()->comment('tweb_penduduk.id');
                    $table->string('dusun', 100)->nullable();
                    $table->string('telepon_lama', 20)->nullable()->comment('telepon data penduduk saat mendaftar');
                    $table->string('status', 15)->comment('dibuat | menunggu | disetujui | ditolak | gagal');
                    $table->integer('diputus_oleh')->nullable()->comment('user.id');
                    $table->dateTime('diputus_pada')->nullable();
                    $table->string('keterangan', 255)->nullable();
                    $table->timestamps();

                    $table->index(['config_id', 'status'], 'satima_dw_status');
                    $table->index(['nomor_wa', 'created_at'], 'satima_dw_nomor');
                    $table->index('id_pend', 'satima_dw_pend');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte tabel daftar WA gagal: ' . $th->getMessage());
        }

        try {
            (new SuratTteSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte seeder (daftar WA) gagal: ' . $th->getMessage());
        }

        cache()->flush();
    }

    public function down(): void
    {
        Schema::dropIfExists('satima_daftar_wa');
    }
};
