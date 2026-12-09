<?php

/*
 *
 * File ini bagian dari:
 *
 * OpenSID
 *
 * Sistem informasi desa sumber terbuka untuk memajukan desa
 *
 * Aplikasi dan source code ini dirilis berdasarkan lisensi GPL V3
 *
 * Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 *
 * Dengan ini diberikan izin, secara gratis, kepada siapa pun yang mendapatkan salinan
 * dari perangkat lunak ini dan file dokumentasi terkait ("Aplikasi Ini"), untuk diperlakukan
 * tanpa batasan, termasuk hak untuk menggunakan, menyalin, mengubah dan/atau mendistribusikan,
 * asal tunduk pada syarat berikut:
 *
 * Pemberitahuan hak cipta di atas dan pemberitahuan izin ini harus disertakan dalam
 * setiap salinan atau bagian penting Aplikasi Ini. Barang siapa yang menghapus atau menghilangkan
 * pemberitahuan ini melanggar ketentuan lisensi Aplikasi Ini.
 *
 * PERANGKAT LUNAK INI DISEDIAKAN "SEBAGAIMANA ADANYA", TANPA JAMINAN APA PUN, BAIK TERSURAT MAUPUN
 * TERSIRAT. PENULIS ATAU PEMEGANG HAK CIPTA SAMA SEKALI TIDAK BERTANGGUNG JAWAB ATAS KLAIM, KERUSAKAN ATAU
 * KEWAJIBAN APAPUN ATAS PENGGUNAAN ATAU LAINNYA TERKAIT APLIKASI INI.
 *
 * @package   OpenSID
 * @author    Tim Pengembang OpenDesa
 * @copyright Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * @copyright Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 *
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\BukuTamu\Models\TamuModel;

/*
 * Satima (2709): skema sama persis dengan migrasi struktur inti 2607
 * (struktur_tabel/2023_12_22_015242_create_buku_tamu_table.php + FK config), karena di 2607 tabel ini
 * dibuat oleh inti dan di 2709 inti tidak lagi membuatnya. Runner modul 2709 menjalankan semua
 * migrasi modul setiap kali migrasi berjalan, jadi migrasi ini wajib idempoten.
 */
return new class () extends Migration {
    public function up(): void
    {
        try {
            if (! Schema::hasTable('buku_tamu')) {
                Schema::create('buku_tamu', static function (Blueprint $table) {
                    $table->integer('id', true);
                    $table->integer('config_id')->nullable()->index('buku_tamu_config_fk');
                    $table->string('nama', 50);
                    $table->string('telepon', 20);
                    $table->string('instansi', 100);
                    $table->boolean('jenis_kelamin')->default(true);
                    $table->text('alamat')->nullable();
                    $table->string('bidang', 100)->nullable();
                    $table->string('keperluan', 100)->nullable();
                    $table->string('foto', 50)->nullable();
                    $table->timestamp('created_at')->nullable()->useCurrent();
                    $table->timestamp('updated_at')->useCurrentOnUpdate()->nullable()->useCurrent();
                    $table->foreign(['config_id'], 'buku_tamu_config_fk')->references(['id'])->on('config')->onUpdate('CASCADE')->onDelete('CASCADE');
                });
            }
        } catch (Throwable $th) {
            log_message('error', 'Migrasi Buku Tamu buku_tamu gagal: ' . $th->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExistsDBGabungan('buku_tamu', static function () {
            TamuModel::withoutConfigId(identitas('id'))->delete();
        });
    }
};
