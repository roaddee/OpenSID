<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul API Satima: API /api/satima/v1 untuk aplikasi Android (Pintu Desa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Providers;

use App\Models\LogNotifikasiAdmin;
use App\Models\LogNotifikasiMandiri;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\ApiSatima\Console\PasangApi;
use Modules\ApiSatima\Console\UjiPush;
use Modules\ApiSatima\Contracts\JembatanSurat;
use Modules\ApiSatima\Http\Middleware\SiapkanApi;
use Modules\ApiSatima\Listeners\PushObserver;
use Modules\ApiSatima\Models\ApiStaf;
use Modules\ApiSatima\Models\ApiWarga;
use Modules\ApiSatima\Services\TanpaJembatanSurat;

class ApiSatimaServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'ApiSatima';

    protected string $moduleNameLower = 'apisatima';

    public function register(): void
    {
        $this->app->singleton(JembatanSurat::class, TanpaJembatanSurat::class);
    }

    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', $this->moduleNameLower);

        $this->loadViewsFrom(FCPATH . 'Modules' . DIRECTORY_SEPARATOR . $this->moduleName . DIRECTORY_SEPARATOR . 'Views', $this->moduleNameLower);

        // Nama tipe pemilik token di personal_access_tokens sejak API masih berada di Modules/SuratTte. Dipertahankan
        // supaya ponsel yang sudah masuk tidak perlu masuk ulang.
        Relation::morphMap([
            'Modules\SuratTte\Models\ApiStaf'  => ApiStaf::class,
            'Modules\SuratTte\Models\ApiWarga' => ApiWarga::class,
        ]);

        $this->daftarkanApi();

        if ($this->app->runningInConsole()) {
            $this->commands([PasangApi::class, UjiPush::class]);
        }

        // Notifikasi warga/pengguna yang dicatat OpenSID diteruskan sebagai push ke aplikasi (aktif hanya bila
        // kredensial Firebase desa/config/firebase-satima.json terpasang).
        LogNotifikasiMandiri::observe(PushObserver::class);
        LogNotifikasiAdmin::observe(PushObserver::class);
    }

    private function daftarkanApi(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::prefix('api/satima/v1')
            ->middleware(['api', SiapkanApi::class])
            ->group(__DIR__ . '/../Routes/api.php');
    }
}
