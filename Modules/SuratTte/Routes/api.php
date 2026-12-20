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
 * Tahap 1 perluasan Android: info desa, profil/PIN/penilaian warga, dokumen syarat.
 * Tahap 3: bantuan, pengaduan, pesan, laporan kehadiran perangkat, lapak milik warga.
 * Tahap 4: perangkat desa — profil, ganti sandi, beranda, absen GPS, riwayat & rekap kehadiran.
 * Dimuat dari SuratTteServiceProvider dengan middleware 'api'. Dokumentasi: Modules/SuratTte/Docs/openapi.yaml.
 */

use Illuminate\Support\Facades\Route;
use Modules\SuratTte\Http\Controllers\Api\AuthController;
use Modules\SuratTte\Http\Controllers\Api\DokumenWargaController;
use Modules\SuratTte\Http\Controllers\Api\InfoController;
use Modules\SuratTte\Http\Controllers\Api\InformasiController;
use Modules\SuratTte\Http\Controllers\Api\LapakWargaController;
use Modules\SuratTte\Http\Controllers\Api\LayananWargaController;
use Modules\SuratTte\Http\Controllers\Api\PerangkatDesaController;
use Modules\SuratTte\Http\Controllers\Api\ProfilWargaController;
use Modules\SuratTte\Http\Controllers\Api\StafController;
use Modules\SuratTte\Http\Controllers\Api\WaMasukController;
use Modules\SuratTte\Http\Controllers\Api\WargaController;
use Modules\SuratTte\Http\Middleware\ApiSuratTteAktif;

// Tanpa login
Route::get('info', [InfoController::class, 'info'])->name('satima.api.info');
// Informasi desa (Tahap 2, tanpa login): data yang sama dengan situs web desa
Route::get('artikel', [InformasiController::class, 'artikel']);
Route::get('artikel/kategori', [InformasiController::class, 'kategori']);
Route::get('artikel/{id}', [InformasiController::class, 'artikelDetail'])->whereNumber('id');
Route::get('agenda', [InformasiController::class, 'agendaDaftar']);
Route::get('galeri', [InformasiController::class, 'galeri']);
Route::get('galeri/{id}', [InformasiController::class, 'galeriDetail'])->whereNumber('id');
Route::get('perangkat', [InformasiController::class, 'perangkat']);
Route::get('pembangunan', [InformasiController::class, 'pembangunan']);
Route::get('pembangunan/{id}', [InformasiController::class, 'pembangunanDetail'])->whereNumber('id');
Route::get('lapak/kategori', [InformasiController::class, 'lapakKategori']);
Route::get('lapak/produk', [InformasiController::class, 'lapakProduk']);
Route::get('lapak/produk/{id}', [InformasiController::class, 'lapakProdukDetail'])->whereNumber('id');

// Webhook pesan WA masuk dari gateway (pendaftaran Layanan Mandiri lewat WA). Kunci rahasia di alamat; tanpa batas
// 60/menit karena semua kiriman datang dari satu alamat IP penyedia (pembatasan per nomor ada di DaftarWa).
Route::match(['get', 'post'], 'wa-masuk/{kunci}', [WaMasukController::class, 'terima'])
    ->where('kunci', '[A-Za-z0-9]{16,64}')
    ->withoutMiddleware('throttle:api')
    ->name('satima.api.wa_masuk');

Route::post('auth/warga', [AuthController::class, 'warga'])->name('satima.api.auth.warga');
Route::post('auth/staf', [AuthController::class, 'staf'])->name('satima.api.auth.staf');

Route::middleware('auth:sanctum')->group(static function (): void {
    Route::get('auth/saya', [AuthController::class, 'saya'])->name('satima.api.auth.saya');
    Route::post('auth/keluar', [AuthController::class, 'keluar'])->name('satima.api.auth.keluar');
    Route::post('perangkat/fcm', [AuthController::class, 'fcm'])->name('satima.api.perangkat.fcm');

    // Warga: profil & akun (Tahap 1). Token terbatas 'ganti-pin' hanya boleh warga/pin.
    Route::get('warga/profil', [ProfilWargaController::class, 'profil']);
    Route::get('warga/profil/biodata', [ProfilWargaController::class, 'biodata']);
    Route::get('warga/profil/kk', [ProfilWargaController::class, 'kk']);
    Route::post('warga/pin', [ProfilWargaController::class, 'gantiPin']);
    Route::post('warga/penilaian', [ProfilWargaController::class, 'penilaian']);

    // Warga: dokumen syarat surat (Tahap 1)
    Route::get('warga/syarat', [DokumenWargaController::class, 'syarat']);
    Route::get('warga/dokumen', [DokumenWargaController::class, 'daftar']);
    Route::post('warga/dokumen', [DokumenWargaController::class, 'tambah']);
    Route::get('warga/dokumen/{id}', [DokumenWargaController::class, 'detail'])->whereNumber('id');
    Route::post('warga/dokumen/{id}', [DokumenWargaController::class, 'ubah'])->whereNumber('id');
    Route::delete('warga/dokumen/{id}', [DokumenWargaController::class, 'hapus'])->whereNumber('id');
    Route::get('warga/dokumen/{id}/unduh', [DokumenWargaController::class, 'unduh'])->whereNumber('id');

    // Warga: layanan (Tahap 3)
    Route::get('warga/bantuan', [LayananWargaController::class, 'bantuan']);
    Route::get('warga/bantuan/{id}/kartu', [LayananWargaController::class, 'bantuanKartu'])->whereNumber('id');
    Route::get('warga/pengaduan', [LayananWargaController::class, 'pengaduan']);
    Route::post('warga/pengaduan', [LayananWargaController::class, 'pengaduanKirim']);
    Route::get('warga/pengaduan/{id}', [LayananWargaController::class, 'pengaduanDetail'])->whereNumber('id');
    Route::get('warga/pesan', [LayananWargaController::class, 'pesanDaftar']);
    Route::post('warga/pesan', [LayananWargaController::class, 'pesanKirim']);
    Route::get('warga/pesan/{uuid}', [LayananWargaController::class, 'pesanBaca'])->whereUuid('uuid');
    Route::get('warga/kehadiran-perangkat', [LayananWargaController::class, 'kehadiranPerangkat']);
    Route::post('warga/kehadiran-perangkat/{id}/lapor', [LayananWargaController::class, 'laporPerangkat'])->whereNumber('id');
    Route::get('warga/lapak', [LapakWargaController::class, 'lapak']);
    Route::post('warga/lapak', [LapakWargaController::class, 'simpanLapak']);
    Route::get('warga/lapak/produk', [LapakWargaController::class, 'produk']);
    Route::post('warga/lapak/produk', [LapakWargaController::class, 'tambahProduk']);
    Route::get('warga/lapak/produk/{id}', [LapakWargaController::class, 'produkDetail'])->whereNumber('id');
    Route::post('warga/lapak/produk/{id}', [LapakWargaController::class, 'ubahProduk'])->whereNumber('id');

    // Perangkat desa (Tahap 4)
    Route::get('staf/profil', [PerangkatDesaController::class, 'profil']);
    Route::post('staf/sandi', [PerangkatDesaController::class, 'gantiSandi']);
    Route::get('staf/beranda', [PerangkatDesaController::class, 'beranda']);
    Route::get('staf/kehadiran/status', [PerangkatDesaController::class, 'kehadiranStatus']);
    Route::post('staf/kehadiran/masuk', [PerangkatDesaController::class, 'kehadiranMasuk']);
    Route::post('staf/kehadiran/keluar', [PerangkatDesaController::class, 'kehadiranKeluar']);
    Route::get('staf/kehadiran', [PerangkatDesaController::class, 'kehadiranRiwayat']);
    Route::get('staf/kehadiran/rekap', [PerangkatDesaController::class, 'kehadiranRekap']);
    Route::get('staf/kehadiran/laporan-warga', [PerangkatDesaController::class, 'laporanWarga']);
    Route::get('staf/kehadiran/{id}/foto', [PerangkatDesaController::class, 'kehadiranFoto'])->whereNumber('id');

    // Warga: permohonan surat semua format Layanan Mandiri (jalur e-Surat & biasa). {id} = permohonan_surat.id
    Route::get('warga/format', [WargaController::class, 'format']);
    Route::get('warga/permohonan', [WargaController::class, 'daftarPermohonan']);
    Route::post('warga/permohonan', [WargaController::class, 'ajukan']);
    Route::get('warga/permohonan/{id}', [WargaController::class, 'permohonan'])->whereNumber('id');
    Route::put('warga/permohonan/{id}', [WargaController::class, 'perbaiki'])->whereNumber('id');
    Route::post('warga/permohonan/{id}/batal', [WargaController::class, 'batal'])->whereNumber('id');
});

// Alur surat TTE: hanya bila alur Surat TTE aktif.
Route::middleware(['auth:sanctum', ApiSuratTteAktif::class . ':surat'])->group(static function (): void {
    // Warga: arsip surat ber-TTE
    Route::get('warga/surat', [WargaController::class, 'daftarSurat']);
    Route::get('warga/surat/{id}/unduh', [WargaController::class, 'unduh'])->whereNumber('id');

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
