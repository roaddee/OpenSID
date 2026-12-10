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
use Modules\SuratTte\Models\SuratTteLog;

/*
 * Jejak audit alur surat TTE. FK hanya ke tabel modul sendiri (cascade).
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_surat_tte_log') && Schema::hasTable('satima_surat_tte')) {
                Schema::create('satima_surat_tte_log', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->unsignedBigInteger('surat_tte_id');
                    $table->string('dari', 20)->nullable()->comment('Tahap asal');
                    $table->string('ke', 20)->nullable()->comment('Tahap tujuan');
                    $table->string('aksi', 30)->comment('mis. setuju_kadus, cetak, unggah_tte, ganti_berkas, unduh_warga');
                    $table->integer('oleh_user_id')->nullable()->comment('user.id admin/kadus');
                    $table->integer('oleh_penduduk_id')->nullable()->comment('tweb_penduduk.id warga');
                    $table->text('catatan')->nullable();
                    $table->string('ip', 45)->nullable();
                    $table->timestamp('created_at')->nullable();

                    $table->index(['surat_tte_id', 'created_at'], 'satima_stl_surat_waktu_idx');
                    $table->index(['config_id', 'created_at'], 'satima_stl_config_waktu_idx');
                    $table->foreign('surat_tte_id', 'satima_stl_surat_tte_fk')
                        ->references('id')->on('satima_surat_tte')
                        ->onUpdate('cascade')->onDelete('cascade');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte satima_surat_tte_log gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExistsDBGabungan('satima_surat_tte_log', SuratTteLog::class);
    }
};
