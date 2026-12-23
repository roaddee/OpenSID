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


namespace Modules\SuratTte\Providers;

use App\Models\LogNotifikasiAdmin;
use App\Models\LogNotifikasiMandiri;
use App\Models\PermohonanSurat;
use App\Models\SettingAplikasi;
use App\Repositories\SettingAplikasiRepository;
use App\Satima\SuratTte\TitikSurat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;
use Modules\SuratTte\Listeners\NotifikasiPushObserver;
use Modules\SuratTte\Listeners\PermohonanSuratObserver;
use Modules\SuratTte\Services\IsianFormat;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Modules\SuratTte\Services\AlurDesa;
use Modules\SuratTte\Services\TitikSuratModul;

class SuratTteServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'SuratTte';

    protected string $moduleNameLower = 'surattte';

    public function register(): void
    {
        // Ganti titik C1–C8 bawaan (tanpa efek) dengan implementasi modul hanya bila alur aktif.
        // Diputuskan saat TitikSurat pertama kali dipakai, bukan saat boot, supaya tidak menyentuh DB lebih awal.
        $this->app->extend(TitikSurat::class, static fn (TitikSurat $bawaan): TitikSurat => TitikSuratModul::bolehAktif() ? new TitikSuratModul() : $bawaan);
    }

    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', $this->moduleNameLower);

        $this->loadViewsFrom(FCPATH . 'Modules' . DIRECTORY_SEPARATOR . $this->moduleName . DIRECTORY_SEPARATOR . 'Views', $this->moduleNameLower);

        $this->daftarkanApi();

        // M7: pemeriksaan kesiapan sebelum pilot (php artisan satima:periksa-surat-tte)
        if ($this->app->runningInConsole()) {
            $this->commands([\Modules\SuratTte\Console\PeriksaKesiapan::class, \Modules\SuratTte\Console\UjiPush::class, \Modules\SuratTte\Console\UjiNotifikasi::class, \Modules\SuratTte\Console\AlurSuratDesa::class]);
        }

        // Permohonan warga masuk tahap kadus, pengajuan ulang setelah ditolak, dan pembatalan.
        // Observer memeriksa sendiri apakah alur aktif dan format ini lewat e-Surat.
        PermohonanSurat::observe(PermohonanSuratObserver::class);

        // Tahap 6b: notifikasi warga/pengguna yang dicatat OpenSID diteruskan sebagai push ke aplikasi Android Satima
        // (aktif hanya bila kredensial Firebase desa/config/firebase-satima.json terpasang).
        LogNotifikasiMandiri::observe(NotifikasiPushObserver::class);
        LogNotifikasiAdmin::observe(NotifikasiPushObserver::class);

        // Token gateway WhatsApp: disembunyikan dari view inti dan tidak terhapus saat form pengaturan disimpan kosong.
        SettingAplikasi::$sensitiveKeys = array_values(array_unique([...SettingAplikasi::$sensitiveKeys, ...PesanSatima::RAHASIA]));
        // Alur surat desa hanya dipilih sekali lewat AlurDesa, tidak lewat form pengaturan mana pun.
        SettingAplikasiRepository::$terkunci = array_values(array_unique([...SettingAplikasiRepository::$terkunci, AlurDesa::SETELAN_AKTIF, AlurDesa::SETELAN_KUNCI]));
        SettingAplikasiRepository::$sandiTetap = array_values(array_unique([...SettingAplikasiRepository::$sandiTetap, ...PesanSatima::RAHASIA]));

        // Nomor/Tanggal Pengantar diisi kepala dusun (atau admin), bukan warga: sembunyikan dari form Layanan Mandiri.
        // Lewat callAfterResolving, bukan facade View: memanggil facade saat boot menyimpan instance view terlalu
        // awal sehingga View::share inti (mis. token CSRF) tidak sampai ke view.
        $this->callAfterResolving('view', static function ($factory): void {
            $factory->composer('layanan_mandiri.surat.form_kode_isian', static function (ViewInstance $view): void {
                $surat = $view->getData()['surat'] ?? null;
                if (! is_array($surat)) {
                    return;
                }

                $kodeWarga = array_map('strtolower', IsianFormat::KODE_TANPA_WARGA);
                $saring    = static fn ($isian): bool => in_array(strtolower((string) (data_get($isian, 'kode') ?? '')), $kodeWarga, true);
                $isian     = $surat['kode_isian'] ?? [];

                $surat['kode_isian'] = $isian instanceof Collection ? $isian->reject($saring)->values() : array_values(array_filter((array) $isian, static fn ($item): bool => ! $saring($item)));
                $view->with('surat', $surat);
            });
        });
    }

    /**
     * M6: rute API /api/satima/v1 (Laravel). Bila alur nonaktif atau tabel token belum dimigrasi, API menjawab 503.
     */
    private function daftarkanApi(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::prefix('api/satima/v1')
            ->middleware(['api', \Modules\SuratTte\Http\Middleware\ApiSuratTteAktif::class])
            ->group(__DIR__ . '/../Routes/api.php');
    }
}
