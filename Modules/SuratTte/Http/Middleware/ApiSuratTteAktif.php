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

namespace Modules\SuratTte\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Services\TitikSuratModul;
use Symfony\Component\HttpFoundation\Response;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Jawaban selalu JSON. Dengan parameter 'surat' (rute surat TTE di API aplikasi) tabel token harus sudah ada dan alur Surat
 * TTE harus aktif; tanpa parameter (webhook WA) tidak bergantung pada modul API.
 */
class ApiSuratTteAktif
{
    public function handle(Request $request, Closure $next, ?string $lingkup = null): Response
    {
        $request->headers->set('Accept', 'application/json');

        if ($lingkup === 'surat' && ! Schema::hasTable('personal_access_tokens')) {
            return response()->json(['message' => 'Layanan aplikasi belum siap. Jalankan: php artisan satima:pasang-api'], 503);
        }

        if ($lingkup === 'surat' && ! TitikSuratModul::bolehAktif()) {
            return response()->json(['message' => 'Layanan surat TTE sedang nonaktif.'], 503);
        }

        $this->siapkanCodeIgniter();

        // Memuat setelan aplikasi sekaligus zona waktu desa (setelan 'timezone'), supaya semua waktu di jawaban API
        // memakai zona desa, bukan UTC.
        try {
            setting('timezone');
        } catch (\Throwable) {
        }

        return $next($request);
    }

    /**
     * Rute Laravel tidak membuat controller CodeIgniter, sehingga helper inti (mis. ci_route, underscore) dan pustaka
     * yang dipakai notifikasi/layanan inti belum dimuat. Buat sekali, seperti pada perintah konsol inti.
     */
    private function siapkanCodeIgniter(): void
    {
        try {
            if (class_exists(\CI_Controller::class) && ! app()->bound(\CI_Controller::class)) {
                app()->make(\CI_Controller::class);
            }
        } catch (\Throwable $e) {
            logger()->warning('SuratTte API: CodeIgniter gagal disiapkan: ' . $e->getMessage());
        }
    }
}
