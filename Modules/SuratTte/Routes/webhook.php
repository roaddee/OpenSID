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

use Illuminate\Support\Facades\Route;
use Modules\SuratTte\Http\Controllers\Api\WaMasukController;

// Webhook pesan WA masuk dari gateway (pendaftaran Layanan Mandiri lewat WA). Kunci rahasia di alamat; tanpa batas
// 60/menit karena semua kiriman datang dari satu alamat IP penyedia (pembatasan per nomor ada di DaftarWa).
Route::match(['get', 'post'], 'wa-masuk/{kunci}', [WaMasukController::class, 'terima'])
    ->where('kunci', '[A-Za-z0-9]{16,64}')
    ->withoutMiddleware('throttle:api')
    ->name('satima.api.wa_masuk');
