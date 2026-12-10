<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace App\Satima;

use App\Satima\SuratTte\TitikSurat;
use App\Services\Kapabilitas\GerbangFitur;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\ServiceProvider;

/**
 * Titik pasang perubahan Satima yang tidak punya "rumah" lagi di berkas inti 2709.
 *
 * Dikumpulkan di satu tempat supaya merge rilis OpenSID berikutnya tidak bentrok dengan berkas inti.
 * Lihat SATIMA.md bagian "Port ke 2709".
 */
class SatimaServiceProvider extends ServiceProvider
{
    /**
     * Berkas penanda anjungan aktif, dibuat/dihapus oleh Panel Satima (switch "Anjungan" per situs).
     * Folder desa/ tidak ikut git, jadi penanda tetap ada setelah update, pindah server, atau pulihkan arsip.
     */
    public const PENANDA_ANJUNGAN = 'desa/config/anjungan_aktif';

    public function register(): void
    {
        // decrypt() tanpa object injection (dulu di illuminate_helper.php 2607)
        $this->app->extend('encrypter', static fn (Encrypter $encrypter): Encrypter => $encrypter instanceof EncrypterAman ? $encrypter : EncrypterAman::dari($encrypter));

        // Titik C1–C8 alur surat TTE e-Surat kabupaten. Bawaan: tanpa efek (perilaku asli OpenSID);
        // Modules/SuratTte menggantinya lewat extend() saat aktif.
        $this->app->singleton(TitikSurat::class);
    }

    public function boot(): void
    {
        // Anjungan aktif per situs lewat berkas penanda Panel Satima, tanpa cek langganan ke
        // layanan.opendesa.id. Di 2709 cek_anjungan() bertanya ke GerbangFitur; tanpa resolver
        // fitur 'anjungan' selalu mati di edisi umum.
        $this->app->make(GerbangFitur::class)->daftarkan('anjungan', static fn (): bool => self::anjunganAktif());
    }

    public static function anjunganAktif(): bool
    {
        static $aktif = null;

        return $aktif ??= is_file(base_path(self::PENANDA_ANJUNGAN));
    }
}
