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
 * Notifikasi WhatsApp & email untuk perangkat desa: pilihan kanal per penerima, riwayat pengiriman, menu Notifikasi
 * WA & Email, dan setelannya (kategori "Notifikasi WA & Email").
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('satima_notifikasi_penerima')) {
                Schema::create('satima_notifikasi_penerima', static function (Blueprint $table): void {
                    $table->increments('id');
                    $table->configId();
                    $table->integer('user_id')->comment('user.id');
                    $table->boolean('wa')->default(true);
                    $table->boolean('email')->default(true);
                    $table->timestamps();

                    $table->unique(['config_id', 'user_id'], 'satima_np_user');
                });
            }

            if (! Schema::hasTable('satima_notifikasi_log')) {
                Schema::create('satima_notifikasi_log', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->integer('user_id')->nullable();
                    $table->string('kanal', 10)->comment('wa | email');
                    $table->string('tujuan', 150);
                    $table->string('judul', 150);
                    $table->boolean('berhasil')->default(false);
                    $table->string('keterangan', 500)->nullable();
                    $table->timestamp('created_at')->nullable();

                    $table->index('created_at', 'satima_nl_waktu');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte tabel notifikasi gagal: ' . $th->getMessage());
        }

        try {
            (new SuratTteSeeder())->run();
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte seeder (notifikasi WA & email) gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('satima_notifikasi_log');
        Schema::dropIfExists('satima_notifikasi_penerima');
    }
};
