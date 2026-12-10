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
// Surat TTE Kabupaten > Format Surat TTE
Route::group('surat_tte_format', ['namespace' => 'SuratTte/BackEnd'], static function (): void {
    Route::get('/', 'SuratTteFormatController@index')->name('surat_tte_format.index');
    Route::post('/datatables', 'SuratTteFormatController@datatables')->name('surat_tte_format.datatables');
    Route::get('/form/{id}', 'SuratTteFormatController@form')->name('surat_tte_format.form');
    Route::post('/update/{id}', 'SuratTteFormatController@update')->name('surat_tte_format.update');
});
