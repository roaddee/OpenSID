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

namespace Modules\ApiSatima\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * API Satima melayani bila tabel token sudah dimigrasi; jawaban selalu JSON.
 */
class SiapkanApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        if (! Schema::hasTable('personal_access_tokens')) {
            return response()->json(['message' => 'Layanan aplikasi belum siap. Jalankan: php artisan satima:pasang-api'], 503);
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
            logger()->warning('Satima API: CodeIgniter gagal disiapkan: ' . $e->getMessage());
        }
    }
}
