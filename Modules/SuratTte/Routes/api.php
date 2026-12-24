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

/*
 * Bagian API /api/satima/v1 milik alur surat TTE, menumpang pada Modules/ApiSatima (login, token, bentuk jawaban).
 * Dokumentasi: Modules/ApiSatima/Docs/openapi.yaml.
 */

use Illuminate\Support\Facades\Route;
use Modules\SuratTte\Http\Controllers\Api\StafController;
use Modules\SuratTte\Http\Controllers\Api\SuratWargaController;
use Modules\SuratTte\Http\Middleware\ApiSuratTteAktif;

// Alur surat TTE: hanya bila alur Surat TTE aktif.
Route::middleware(['auth:sanctum', ApiSuratTteAktif::class . ':surat'])->group(static function (): void {
    // Warga: arsip surat ber-TTE
    Route::get('warga/surat', [SuratWargaController::class, 'daftarSurat']);
    Route::get('warga/surat/{id}/unduh', [SuratWargaController::class, 'unduh'])->whereNumber('id');

    // Kepala dusun
    Route::get('kadus/antrean', [StafController::class, 'antrean']);
    Route::get('kadus/antrean/{id}', [StafController::class, 'antreanDetail'])->whereNumber('id');
    Route::get('kadus/antrean/{id}/syarat/{dokumen}', [StafController::class, 'antreanSyarat'])->whereNumber(['id', 'dokumen']);
    Route::post('kadus/antrean/{id}/setujui', [StafController::class, 'setujui'])->whereNumber('id');
    Route::post('kadus/antrean/{id}/tolak', [StafController::class, 'tolak'])->whereNumber('id');
    Route::get('kadus/register', [StafController::class, 'register']);

    // Admin / kades
    Route::get('admin/surat', [StafController::class, 'daftar']);
    Route::get('admin/surat/{id}', [StafController::class, 'detail'])->whereNumber('id');
    Route::get('admin/surat/{id}/unduh', [StafController::class, 'unduh'])->whereNumber('id');
    Route::post('admin/surat/{id}/tandai-dikirim', [StafController::class, 'tandai'])->whereNumber('id');
    Route::post('admin/surat/{id}/unggah-tte', [StafController::class, 'unggah'])->whereNumber('id');
    Route::post('admin/surat/{id}/batal-cetak', [StafController::class, 'batal'])->whereNumber('id');

    // Arsip ber-TTE (admin, kades, kadus)
    Route::get('arsip', [StafController::class, 'arsip']);
    Route::get('arsip/{id}/unduh', [StafController::class, 'arsipUnduh'])->whereNumber('id');
});
