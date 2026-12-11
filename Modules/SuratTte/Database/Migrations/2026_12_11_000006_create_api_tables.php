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
 * M6 — API per peran (/api/satima/v1): tabel token Laravel Sanctum (skema bawaan Sanctum, dibuat hanya bila belum
 * ada) dan tabel perangkat untuk token FCM aplikasi Android.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('personal_access_tokens')) {
                Schema::create('personal_access_tokens', static function (Blueprint $table): void {
                    $table->id();
                    $table->morphs('tokenable');
                    $table->text('name');
                    $table->string('token', 64)->unique();
                    $table->text('abilities')->nullable();
                    $table->timestamp('last_used_at')->nullable();
                    $table->timestamp('expires_at')->nullable()->index();
                    $table->timestamps();
                });
            }

            if (! Schema::hasTable('satima_api_perangkat')) {
                Schema::create('satima_api_perangkat', static function (Blueprint $table): void {
                    $table->bigIncrements('id');
                    $table->configId();
                    $table->unsignedBigInteger('token_id')->comment('personal_access_tokens.id');
                    $table->string('fcm_token', 255)->nullable();
                    $table->string('platform', 20)->nullable();
                    $table->timestamps();

                    $table->unique('token_id', 'satima_ap_token_unique');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi SuratTte tabel API gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('satima_api_perangkat');
    }
};
