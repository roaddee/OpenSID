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

use App\Models\PermohonanSurat;
use App\Satima\SuratTte\TitikSurat;
use Illuminate\Support\ServiceProvider;
use Modules\SuratTte\Listeners\PermohonanSuratObserver;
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

        // Permohonan warga masuk tahap kadus, pengajuan ulang setelah ditolak, dan pembatalan.
        // Observer memeriksa sendiri apakah alur aktif dan format ini lewat e-Surat.
        PermohonanSurat::observe(PermohonanSuratObserver::class);
    }
}
