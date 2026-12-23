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

namespace Modules\SuratTte\Console;

use Illuminate\Console\Command;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Services\AlurDesa;

/**
 * Lihat atau koreksi alur surat desa (untuk pengelola server; di web pilihan hanya sekali).
 *
 *   php artisan satima:alur-surat                  lihat alur dan kuncinya
 *   php artisan satima:alur-surat kadus            ganti ke verifikasi kepala dusun + e-Surat
 *   php artisan satima:alur-surat standar          ganti ke alur standar (ditolak bila sudah ada surat alur kadus)
 *   php artisan satima:alur-surat standar --paksa  hanya untuk situs demo hasil salinan data desa lain
 */
class AlurSuratDesa extends Command
{
    protected $signature = 'satima:alur-surat {alur? : standar atau kadus} {--paksa : Abaikan surat yang sudah ada di alur kepala dusun}';

    protected $description = 'Lihat atau koreksi alur surat desa: standar OpenSID, atau verifikasi kepala dusun + e-Surat.';

    public function handle(): int
    {
        $alur = $this->argument('alur');

        if ($alur !== null) {
            try {
                AlurDesa::koreksi((string) $alur, (bool) $this->option('paksa'));
            } catch (AlurSuratException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        $kunci = AlurDesa::kunci();
        $this->info('Alur surat: ' . AlurDesa::LABEL[$kunci['alur'] ?? AlurDesa::berlaku()]);
        $this->line($kunci ? "Dikunci {$kunci['waktu']} oleh {$kunci['oleh']}." : 'Belum dikunci: super admin masih bisa memilih di Pengaturan Surat > tab Alur Surat.');
        $this->line('Surat di alur kepala dusun: ' . AlurDesa::jumlahSuratKadus());

        return self::SUCCESS;
    }
}
