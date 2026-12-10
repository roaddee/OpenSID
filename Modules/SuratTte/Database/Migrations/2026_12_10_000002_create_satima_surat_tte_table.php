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
use Modules\SuratTte\Models\SuratTte;

/*
 * Satu baris per surat di jalur e-Surat kabupaten. Rujukan ke tabel inti hanya diindeks, tanpa
 * foreign key, supaya merge rilis dan migrasi inti tidak tertahan oleh tabel modul.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_surat_tte')) {
                Schema::create('satima_surat_tte', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->string('jalur', 10)->comment('online (permohonan warga) / offline (lewat admin)');
                    $table->integer('permohonan_id')->nullable()->comment('permohonan_surat.id; null untuk offline');
                    $table->integer('log_surat_id')->nullable()->comment('log_surat.id, diisi saat cetak');
                    $table->integer('format_surat_id')->comment('tweb_surat_format.id');
                    $table->integer('id_pend')->nullable()->comment('Penduduk subjek surat (kunci arsip warga)');
                    $table->integer('id_pend_pemohon')->nullable()->comment('Pemohon bila berbeda dari subjek');
                    $table->integer('wilayah_id')->nullable()->comment('tweb_wil_clusterdesa.id dusun penentu');
                    $table->string('dusun', 200)->nullable()->comment('Nama dusun penentu, dibekukan saat diajukan');
                    $table->string('nomor_pengantar', 100)->nullable()->comment('Nomor surat pengantar kadus (bukan nomor surat)');
                    $table->date('tanggal_pengantar')->nullable();
                    $table->string('pengantar_diisi', 10)->nullable()->comment('kadus / admin');
                    $table->string('tahap', 20)->comment('Modules\SuratTte\Enums\Tahap');
                    $table->string('nomor', 100)->nullable()->comment('Nomor surat dari e-Surat kabupaten');
                    $table->date('tanggal_tte')->nullable();
                    $table->string('tautan_verifikasi', 255)->nullable();
                    $table->string('berkas_asli', 255)->nullable()->comment('PDF cetakan OpenSID (desa/arsip/)');
                    $table->string('berkas_tte', 255)->nullable()->comment('PDF ber-TTE (desa/arsip/)');
                    $table->char('hash_tte', 64)->nullable()->comment('SHA-256 berkas ber-TTE');
                    $table->dateTime('dikirim_pada')->nullable();
                    $table->integer('dikirim_oleh')->nullable()->comment('user.id');
                    $table->dateTime('diunggah_pada')->nullable();
                    $table->integer('diunggah_oleh')->nullable()->comment('user.id');
                    $table->dateTime('diambil_pada')->nullable();
                    $table->text('catatan')->nullable();
                    $table->timestamps();

                    $table->unique(['config_id', 'permohonan_id'], 'satima_st_config_permohonan_unique');
                    $table->unique(['config_id', 'log_surat_id'], 'satima_st_config_log_unique');
                    $table->unique(['config_id', 'nomor'], 'satima_st_config_nomor_unique');
                    $table->index(['config_id', 'tahap'], 'satima_st_config_tahap_idx');
                    $table->index(['config_id', 'wilayah_id', 'tahap'], 'satima_st_config_wilayah_tahap_idx');
                    $table->index(['config_id', 'wilayah_id', 'nomor_pengantar'], 'satima_st_config_wilayah_pengantar_idx');
                    $table->index(['config_id', 'id_pend'], 'satima_st_config_pend_idx');
                    $table->index(['config_id', 'id_pend_pemohon'], 'satima_st_config_pemohon_idx');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte satima_surat_tte gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExistsDBGabungan('satima_surat_tte', SuratTte::class);
    }
};
