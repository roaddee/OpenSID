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
use Modules\SuratTte\Models\SuratTteFormat;

/*
 * Setelan per format surat. Idempoten: runner 2709 menjalankan semua migrasi modul setiap kali
 * migrasi berjalan, dan satu migrasi yang gagal menghentikan modul sesudahnya.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_surat_tte_format')) {
                Schema::create('satima_surat_tte_format', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->integer('format_surat_id')->comment('tweb_surat_format.id (tanpa FK)');
                    $table->tinyInteger('aktif')->default(1)->comment('Format ini lewat e-Surat kabupaten');
                    $table->tinyInteger('pakai_kadus')->default(1)->comment('Permohonan warga perlu persetujuan kadus');
                    $table->string('isian_dusun', 100)->nullable()->comment('Kode isian form penentu dusun; null = domisili pemohon');
                    $table->string('placeholder_nomor', 100)->nullable()->comment('Pengganti nomor pada pratinjau draf; null = setelan modul');
                    $table->timestamps();

                    $table->unique(['config_id', 'format_surat_id'], 'satima_stf_config_format_unique');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte satima_surat_tte_format gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExistsDBGabungan('satima_surat_tte_format', SuratTteFormat::class);
    }
};
