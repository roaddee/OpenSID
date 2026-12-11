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
 * M6 — API per peran untuk aplikasi Android: /api/satima/v1 (Laravel, bukan router CodeIgniter).
 * Dimuat dari SuratTteServiceProvider dengan middleware 'api'. Dokumentasi: Modules/SuratTte/Docs/openapi.yaml.
 */

use Illuminate\Support\Facades\Route;
use Modules\SuratTte\Http\Controllers\Api\AuthController;
use Modules\SuratTte\Http\Controllers\Api\StafController;
use Modules\SuratTte\Http\Controllers\Api\WargaController;

Route::post('auth/warga', [AuthController::class, 'warga'])->name('satima.api.auth.warga');
Route::post('auth/staf', [AuthController::class, 'staf'])->name('satima.api.auth.staf');

Route::middleware('auth:sanctum')->group(static function (): void {
    Route::get('auth/saya', [AuthController::class, 'saya'])->name('satima.api.auth.saya');
    Route::post('auth/keluar', [AuthController::class, 'keluar'])->name('satima.api.auth.keluar');
    Route::post('perangkat/fcm', [AuthController::class, 'fcm'])->name('satima.api.perangkat.fcm');

    // Warga
    Route::get('warga/format', [WargaController::class, 'format']);
    Route::get('warga/permohonan', [WargaController::class, 'daftarPermohonan']);
    Route::post('warga/permohonan', [WargaController::class, 'ajukan']);
    Route::get('warga/permohonan/{id}', [WargaController::class, 'permohonan'])->whereNumber('id');
    Route::put('warga/permohonan/{id}', [WargaController::class, 'perbaiki'])->whereNumber('id');
    Route::post('warga/permohonan/{id}/batal', [WargaController::class, 'batal'])->whereNumber('id');
    Route::get('warga/surat', [WargaController::class, 'daftarSurat']);
    Route::get('warga/surat/{id}/unduh', [WargaController::class, 'unduh'])->whereNumber('id');

    // Kepala dusun
    Route::get('kadus/antrean', [StafController::class, 'antrean']);
    Route::get('kadus/antrean/{id}', [StafController::class, 'antreanDetail'])->whereNumber('id');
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
