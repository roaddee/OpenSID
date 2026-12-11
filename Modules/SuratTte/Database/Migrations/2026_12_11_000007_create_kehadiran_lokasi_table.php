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

/*
 * Perluasan API Android tahap 4: lokasi GPS setiap absen masuk/keluar lewat aplikasi (bukti bahwa perangkat berada
 * di radius kantor). Kehadirannya sendiri tetap dicatat di tabel inti kehadiran_perangkat_desa.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_kehadiran_lokasi')) {
                Schema::create('satima_kehadiran_lokasi', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->integer('kehadiran_id')->comment('kehadiran_perangkat_desa.id');
                    $table->integer('pamong_id');
                    $table->integer('user_id')->nullable();
                    $table->string('jenis', 10)->comment('masuk | keluar');
                    $table->decimal('lat', 10, 7);
                    $table->decimal('lng', 10, 7);
                    $table->decimal('akurasi', 8, 2)->nullable()->comment('meter');
                    $table->decimal('jarak', 10, 2)->comment('meter dari kantor desa');
                    $table->unsignedBigInteger('token_id')->nullable()->comment('personal_access_tokens.id');
                    $table->timestamp('created_at')->nullable();

                    $table->index(['pamong_id', 'created_at'], 'satima_kl_pamong_waktu');
                    $table->index('kehadiran_id', 'satima_kl_kehadiran');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte tabel lokasi kehadiran gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('satima_kehadiran_lokasi');
    }
};
