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

// BACKEND
// Alamat menu dipertahankan sejak API masih di Modules/SuratTte.

// Perangkat API (token aplikasi Android)
Route::group('surat_tte_api', ['namespace' => 'ApiSatima/BackEnd'], static function (): void {
    Route::get('/', 'PerangkatApiController@index')->name('surat_tte_api.index');
    Route::post('/datatables', 'PerangkatApiController@datatables')->name('surat_tte_api.datatables');
    Route::post('/cabut/{id}', 'PerangkatApiController@cabut')->name('surat_tte_api.cabut');
});

// Kehadiran > Absen Aplikasi (lokasi GPS + selfie absen perangkat lewat aplikasi Android)
Route::group('surat_tte_absen', ['namespace' => 'ApiSatima/BackEnd'], static function (): void {
    Route::get('/', 'AbsenAplikasiController@index')->name('surat_tte_absen.index');
    Route::post('/datatables', 'AbsenAplikasiController@datatables')->name('surat_tte_absen.datatables');
    Route::get('/foto/{id}', 'AbsenAplikasiController@foto')->name('surat_tte_absen.foto');
});
