<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace App\Satima\SuratTte;

use App\Models\LogSurat;
use App\Models\PermohonanSurat;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Jembatan antara berkas inti dan modul Surat TTE (alur surat ber-TTE lewat e-Surat kabupaten).
 *
 * Setiap titik perubahan inti (C1–C8, lihat SATIMA.md) hanya memanggil kelas ini. Implementasi bawaan
 * di sini tidak melakukan apa pun dan mengembalikan perilaku asli OpenSID, sehingga inti tetap berjalan
 * sama bila Modules/SuratTte tidak ada atau setelan `satima_surat_tte_aktif` mati.
 *
 * Modul mengganti implementasinya lewat container (`extend`) saat aktif. Didaftarkan sebagai singleton
 * oleh {@see \App\Satima\SatimaServiceProvider}.
 */
class TitikSurat
{
    /**
     * Implementasi yang berlaku untuk permintaan ini (bawaan atau milik modul).
     */
    public static function pakai(): static
    {
        return app(self::class);
    }

    /**
     * Apakah alur surat TTE e-Surat aktif di desa ini.
     */
    public function aktif(): bool
    {
        return false;
    }

    /**
     * Apakah format surat ini lewat e-Surat kabupaten (nomor dari e-Surat, tanpa register desa).
     * Dipakai C2 (pdf), C3 (cetak dari konsep), dan C4 (kolom nomor di form).
     */
    public function jalurTte(?int $formatSuratId): bool
    {
        return false;
    }

    /**
     * C2: dipanggil setelah surat jalur TTE dicetak dan log_surat tersimpan.
     */
    public function dicetak(LogSurat $logSurat, ?int $permohonanId = null): void
    {
    }

    /**
     * C5: saring antrean permohonan admin (menyembunyikan permohonan yang masih menunggu kadus).
     */
    public function saringAntreanAdmin(Builder $query): Builder
    {
        return $query;
    }

    /**
     * C6: permohonan yang terkait dengan surat ini, atau null untuk memakai pencocokan nomor bawaan.
     */
    public function permohonanUntuk(LogSurat $surat): ?PermohonanSurat
    {
        return null;
    }

    /**
     * C7: nomor surat dari e-Surat kabupaten, atau null untuk memakai penomoran bawaan.
     */
    public function nomorSurat(LogSurat $surat): ?string
    {
        return null;
    }

    /**
     * C8: saring arsip surat di Layanan Mandiri (menyembunyikan surat jalur TTE sebelum ber-TTE).
     */
    public function saringArsipWarga(Builder $query): Builder
    {
        return $query;
    }

    /**
     * C8: boleh tidaknya warga mengunduh surat ini; null = ikuti aturan bawaan.
     */
    public function bolehUnduhWarga(LogSurat $surat): ?bool
    {
        return null;
    }

    /**
     * C8: dipanggil saat warga mengunduh surat dari Layanan Mandiri.
     */
    public function diunduhWarga(LogSurat $surat): void
    {
    }
}
