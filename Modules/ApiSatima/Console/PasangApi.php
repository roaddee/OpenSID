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

namespace Modules\ApiSatima\Console;

use App\Traits\Migrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\ApiSatima\Database\Seeders\ModulSeeder;
use Throwable;

/**
 * Pasang atau perbarui modul setelah foldernya disalin ke Modules/ApiSatima: tabel, menu, dan setelan. Aman diulang.
 *
 *   php artisan satima:pasang-api
 *   php artisan satima:pasang-api --periksa   (hanya memeriksa kecocokan versi OpenSID, tanpa mengubah apa pun)
 */
class PasangApi extends Command
{
    use Migrator;

    protected $signature = 'satima:pasang-api {--periksa : hanya periksa kecocokan dengan OpenSID ini}';

    protected $description = 'Pasang tabel, menu, dan setelan API aplikasi Pintu Desa.';

    /**
     * Bagian inti OpenSID yang dipanggil modul, selain kelas yang diimpor (kelas dibaca dari berkas modul sendiri).
     */
    private const METODE = [
        \App\Models\Artikel::class         => ['scopeActive'],
        \App\Models\Dokumen::class         => ['scopeHidup'],
        \App\Models\FormatSurat::class     => ['scopeKunci', 'scopeSiapCetak', 'scopeMandiri'],
        \App\Models\Galery::class          => ['scopeActive'],
        \App\Models\Pamong::class          => ['scopeAktif'],
        \App\Models\Pembangunan::class     => ['scopeActive'],
        \App\Models\PendudukMandiri::class => ['penduduk'],
        \App\Models\PesanMandiri::class    => ['hasDelay'],
        \App\Models\Wilayah::class         => ['scopeDusun'],
        Migrator::class                    => ['createModul', 'createModuls', 'createSettings', 'jalankanMigrasiModule'],
    ];

    private const FUNGSI = ['bilangan', 'can', 'ci_route', 'identitas', 'namafile', 'setting', 'tgl_indo2'];

    public function handle(): int
    {
        // Helper CodeIgniter (mis. ci_route) baru ada setelah controller dibuat, sama seperti di SiapkanApi.
        if (class_exists(\CI_Controller::class) && ! app()->bound(\CI_Controller::class)) {
            app()->make(\CI_Controller::class);
        }

        $beda = $this->bedaInti();
        foreach ($beda as $bagian) {
            $this->warn('Tidak ada di OpenSID ini: ' . $bagian);
        }
        if ($this->option('periksa')) {
            $this->line($beda === [] ? 'Semua bagian OpenSID yang dipakai API tersedia.' : count($beda) . ' bagian perlu disesuaikan.');

            return $beda === [] ? self::SUCCESS : self::FAILURE;
        }

        try {
            $this->jalankanMigrasiModule('ApiSatima');
        } catch (Throwable $e) {
            $this->error('Pemasangan gagal: ' . $e->getMessage());

            return self::FAILURE;
        }

        $kurang = array_filter(['personal_access_tokens', 'satima_api_perangkat', 'satima_kehadiran_lokasi'], static fn (string $tabel): bool => ! Schema::hasTable($tabel));
        if ($kurang !== [] || ! \App\Models\Modul::where('slug', ModulSeeder::SLUG_API)->exists()) {
            $this->error('Pemasangan belum lengkap' . ($kurang === [] ? '' : ' (tabel: ' . implode(', ', $kurang) . ')') . '. Periksa storage/logs.');

            return self::FAILURE;
        }

        $this->info('API Satima terpasang. Periksa: ' . rtrim((string) config('app.url'), '/') . '/api/satima/v1/info');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function bedaInti(): array
    {
        $beda = [];
        foreach (File::allFiles(dirname(__DIR__)) as $berkas) {
            if ($berkas->getExtension() !== 'php' || ! preg_match_all('/^use ((?:App|Laravel|Spatie|Modules\\\\(?:Kehadiran|Lapak))\\\\[\w\\\\]+)/m', $berkas->getContents(), $cocok)) {
                continue;
            }
            foreach ($cocok[1] as $kelas) {
                if (! class_exists($kelas) && ! trait_exists($kelas) && ! interface_exists($kelas)) {
                    $beda[] = $kelas;
                }
            }
        }
        foreach (self::METODE as $kelas => $metode) {
            foreach ($metode as $nama) {
                if ((class_exists($kelas) || trait_exists($kelas)) && ! method_exists($kelas, $nama)) {
                    $beda[] = $kelas . '::' . $nama . '()';
                }
            }
        }
        foreach (self::FUNGSI as $fungsi) {
            if (! function_exists($fungsi)) {
                $beda[] = $fungsi . '()';
            }
        }

        return array_values(array_unique($beda));
    }
}
