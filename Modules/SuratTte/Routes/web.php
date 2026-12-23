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


// BACKEND
// Surat TTE Kabupaten > Daftar Surat TTE
Route::group('surat_tte', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteController@index')->name('surat_tte.index');
    Route::post('/datatables', 'SuratTteController@datatables')->name('surat_tte.datatables');
    Route::get('/unduh/{id}/{versi?}', 'SuratTteController@unduh')->name('surat_tte.unduh');
    Route::post('/tandai/{id}', 'SuratTteController@tandai')->name('surat_tte.tandai');
    Route::post('/unggah/{id}', 'SuratTteController@unggah')->name('surat_tte.unggah');
    Route::post('/batal/{id}', 'SuratTteController@batal')->name('surat_tte.batal');
    Route::get('/buka/{id}', 'SuratTteController@buka')->name('surat_tte.buka');
});

// Surat TTE Kabupaten > Arsip Surat TTE (admin: semua; kadus: dusun penentu + dusun domisili warga)
Route::group('surat_tte_arsip', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteArsipController@index')->name('surat_tte_arsip.index');
    Route::post('/datatables', 'SuratTteArsipController@datatables')->name('surat_tte_arsip.datatables');
    Route::get('/unduh/{id}', 'SuratTteArsipController@unduh')->name('surat_tte_arsip.unduh');
});

// Surat TTE Kabupaten > Perangkat API (token aplikasi Android)
Route::group('surat_tte_api', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteApiController@index')->name('surat_tte_api.index');
    Route::post('/datatables', 'SuratTteApiController@datatables')->name('surat_tte_api.datatables');
    Route::post('/cabut/{id}', 'SuratTteApiController@cabut')->name('surat_tte_api.cabut');
});

// Surat TTE Kabupaten > Absen Aplikasi (lokasi GPS + selfie absen perangkat lewat aplikasi Android)
Route::group('surat_tte_absen', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteAbsenController@index')->name('surat_tte_absen.index');
    Route::post('/datatables', 'SuratTteAbsenController@datatables')->name('surat_tte_absen.datatables');
    Route::get('/foto/{id}', 'SuratTteAbsenController@foto')->name('surat_tte_absen.foto');
});

// Surat TTE Kabupaten > Format Surat TTE
Route::group('surat_tte_format', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteFormatController@index')->name('surat_tte_format.index');
    Route::post('/datatables', 'SuratTteFormatController@datatables')->name('surat_tte_format.datatables');
    Route::get('/form/{id}', 'SuratTteFormatController@form')->name('surat_tte_format.form');
    Route::post('/update/{id}', 'SuratTteFormatController@update')->name('surat_tte_format.update');
});

// Surat TTE Kabupaten > Antrean Kepala Dusun
Route::group('surat_tte_kadus', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteKadusController@index')->name('surat_tte_kadus.index');
    Route::post('/datatables', 'SuratTteKadusController@datatables')->name('surat_tte_kadus.datatables');
    Route::get('/detail/{id}', 'SuratTteKadusController@detail')->name('surat_tte_kadus.detail');
    Route::get('/syarat/{id}/{dokumen}', 'SuratTteKadusController@syarat')->name('surat_tte_kadus.syarat');
    Route::post('/setujui/{id}', 'SuratTteKadusController@setujui')->name('surat_tte_kadus.setujui');
    Route::post('/tolak/{id}', 'SuratTteKadusController@tolak')->name('surat_tte_kadus.tolak');
});

// Surat TTE Kabupaten > Register Pengantar Kadus
Route::group('surat_tte_pengantar', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTtePengantarController@index')->name('surat_tte_pengantar.index');
    Route::post('/datatables', 'SuratTtePengantarController@datatables')->name('surat_tte_pengantar.datatables');
});

// Surat TTE Kabupaten > Notifikasi WA & Email (kabar surat ke WhatsApp/email perangkat desa)
Route::group('surat_tte_notifikasi', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteNotifikasiController@index')->name('surat_tte_notifikasi.index');
    Route::post('/atur/{id}/{kanal}/{nyala}', 'SuratTteNotifikasiController@atur')->name('surat_tte_notifikasi.atur');
    Route::post('/uji/{id}', 'SuratTteNotifikasiController@uji')->name('surat_tte_notifikasi.uji');
    Route::post('/uji_warga', 'SuratTteNotifikasiController@uji_warga')->name('surat_tte_notifikasi.uji_warga');
});

// Surat TTE Kabupaten > Pendaftaran Mandiri WA (warga mendaftar Layanan Mandiri lewat WA desa; kadus/operator memutus)
Route::group('surat_tte_daftar_wa', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteDaftarWaController@index')->name('surat_tte_daftar_wa.index');
    Route::post('/setujui/{id}', 'SuratTteDaftarWaController@setujui')->name('surat_tte_daftar_wa.setujui');
    Route::post('/tolak/{id}', 'SuratTteDaftarWaController@tolak')->name('surat_tte_daftar_wa.tolak');
});

// Pengaturan Surat > tab Alur Surat: pilihan alur surat desa (sekali)
Route::group('surat_tte_alur', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::post('/pilih', 'SuratTteAlurController@pilih')->name('surat_tte_alur.pilih');
});
