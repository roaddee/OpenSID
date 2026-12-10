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
use Modules\SuratTte\Models\SuratKadus;

/*
 * Keputusan kepala dusun per putaran. FK hanya ke tabel modul sendiri (cascade).
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_surat_kadus') && Schema::hasTable('satima_surat_tte')) {
                Schema::create('satima_surat_kadus', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->unsignedBigInteger('surat_tte_id');
                    $table->unsignedSmallInteger('putaran')->default(1)->comment('1, 2, ... setiap pengajuan ulang');
                    $table->integer('wilayah_id')->nullable()->comment('Dusun penentu pada putaran ini');
                    $table->string('dusun', 200)->nullable();
                    $table->string('status', 10)->default('menunggu')->comment('menunggu / setuju / tolak');
                    $table->string('nomor_pengantar', 100)->nullable()->comment('Wajib bila setuju');
                    $table->date('tanggal_pengantar')->nullable();
                    $table->text('alasan')->nullable()->comment('Wajib bila tolak');
                    $table->integer('diputus_oleh')->nullable()->comment('user.id kadus atau admin');
                    $table->tinyInteger('atas_nama_kadus')->default(0)->comment('1 = diputus admin atas nama kadus');
                    $table->dateTime('diputus_pada')->nullable();
                    $table->timestamps();

                    $table->unique(['surat_tte_id', 'putaran'], 'satima_sk_surat_putaran_unique');
                    $table->index(['config_id', 'wilayah_id', 'status'], 'satima_sk_config_wilayah_status_idx');
                    $table->foreign('surat_tte_id', 'satima_sk_surat_tte_fk')
                        ->references('id')->on('satima_surat_tte')
                        ->onUpdate('cascade')->onDelete('cascade');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte satima_surat_kadus gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExistsDBGabungan('satima_surat_kadus', SuratKadus::class);
    }
};
