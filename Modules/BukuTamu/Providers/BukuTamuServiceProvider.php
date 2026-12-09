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

namespace Modules\BukuTamu\Providers;

use Illuminate\Support\ServiceProvider;

class BukuTamuServiceProvider extends ServiceProvider
{
    /**
     * @var string
     */
    protected $moduleName = 'BukuTamu';

    /**
     * @var string
     */
    protected $moduleNameLower = 'bukutamu';

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();

        // Satima (2709): EventServiceProvider inti tidak lagi memetakan event Buku Tamu;
        // sesuai konvensi 2709, listener didaftarkan oleh ServiceProvider modul.
        // Satima (2709): Admin_Controller inti tidak lagi menghitung notifikasi Buku Tamu.
        // callAfterResolving, bukan facade View: memanggil facade saat boot membuat view factory
        // terlalu dini sehingga View::share() inti (mis. $list_setting) tidak sampai ke view.
        $this->callAfterResolving('view', static function ($factory): void {
            $factory->composer('admin.layouts.partials.header', static function ($view): void {
                try {
                    $view->with('notif_buku_tamu', \Modules\BukuTamu\Models\TamuModel::baru()->count());
                } catch (\Throwable) {
                    $view->with('notif_buku_tamu', 0); // tabel belum ada (mis. sebelum migrasi modul)
                }
            });
        });

        \Illuminate\Support\Facades\Event::listen(
            \App\Events\BukuTamu\TamuSubmitted::class,
            \App\Listeners\BukuTamu\SendTamuNotification::class,
        );
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $sourcePath = FCPATH . 'Modules' . DIRECTORY_SEPARATOR . $this->moduleName . DIRECTORY_SEPARATOR . 'Views';

        $this->loadViewsFrom($sourcePath, $this->moduleNameLower);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            $this->moduleNameLower
        );
    }
}
