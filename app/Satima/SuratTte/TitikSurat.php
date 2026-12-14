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
use Closure;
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
     * C1 (pratinjau), C2 (pdf), C3 (cetak dari konsep): siapkan data surat jalur TTE sebelum kode isian diganti.
     * Untuk jalur TTE: kode [format_nomor_surat] menjadi nomor e-Surat apa adanya (atau placeholder bila nomor
     * belum diisi), dan id permohonan dibawa di input supaya tetap ada setelah disimpan sebagai konsep.
     *
     * @param array<string, mixed> $logSurat data log_surat yang sedang disusun (memuat 'surat' dan 'input')
     *
     * @return array<string, mixed>
     */
    public function siapkanCetak(array $logSurat, ?int $permohonanId = null): array
    {
        return $logSurat;
    }

    /**
     * C2: alasan surat jalur TTE belum boleh dicetak (mis. nomor e-Surat atau pengantar kosong); null = boleh.
     *
     * @param array<string, mixed> $cetak data surat di sesi (log_surat)
     */
    public function tolakCetak(array $cetak): ?string
    {
        return null;
    }

    /**
     * C2: sesaat sebelum log_surat disimpan. Jalur TTE: no_surat register desa dikosongkan dan nama berkas arsip
     * dibuat unik.
     *
     * @param array<string, mixed> $logSurat
     * @param array<string, mixed> $cetak
     *
     * @return array<string, mixed>
     */
    public function sebelumSimpan(array $logSurat, array $cetak): array
    {
        return $logSurat;
    }

    /**
     * C2: setelah surat jalur TTE dicetak (log_surat sudah ada, belum disimpan final).
     *
     * @param array<string, mixed> $cetak
     */
    public function dicetak(LogSurat $logSurat, array $cetak): void
    {
    }

    /**
     * C4: view pengganti kolom nomor surat di form admin, atau null untuk kolom bawaan.
     *
     * @param mixed $surat format surat (model atau array) yang sedang diisi
     */
    public function viewNomorSurat(mixed $surat): ?string
    {
        return null;
    }

    /**
     * C5: saring antrean permohonan admin (menyembunyikan permohonan yang masih menunggu kadus).
     */
    public function saringAntreanAdmin(Builder $query): Builder
    {
        return $query;
    }

    /**
     * C6: permohonan yang terkait dengan surat ini. Bawaan: pencocokan nomor inti ($bawaan). Untuk surat jalur
     * TTE (no_surat kosong) pencocokan nomor bisa salah pasang, jadi modul memakai kaitan yang disimpannya
     * (null untuk surat offline tanpa permohonan).
     *
     * @param Closure(): ?PermohonanSurat $bawaan
     */
    public function permohonanUntuk(LogSurat $surat, Closure $bawaan): ?PermohonanSurat
    {
        return $bawaan();
    }

    /**
     * C7: nomor surat dari e-Surat kabupaten, atau null untuk memakai penomoran bawaan.
     */
    public function nomorSurat(LogSurat $surat): ?string
    {
        return null;
    }

    /**
     * C8: arsip surat di Layanan Mandiri untuk penduduk ini. Bawaan: surat dengan id_pend penduduk tersebut.
     */
    public function saringArsipWarga(Builder $query, int $idPend): Builder
    {
        return $query->where('id_pend', $idPend);
    }

    /**
     * C8: surat yang boleh diunduh warga ini di luar aturan bawaan (mis. pemohon yang bukan subjek surat);
     * null = cari dengan aturan bawaan.
     */
    public function suratWarga(int $id, int $idPend): ?LogSurat
    {
        return null;
    }

    /**
     * C8: boleh tidaknya warga mengunduh surat ini; null = ikuti aturan bawaan (setelan tte).
     */
    public function bolehUnduhWarga(LogSurat $surat): ?bool
    {
        return null;
    }

    /**
     * C8: dipanggil saat warga mengunduh surat dari Layanan Mandiri.
     */
    public function diunduhWarga(LogSurat $surat, int $idPend): void
    {
    }

    /**
     * C8: tombol status (dan unduh) permohonan di daftar Permohonan Surat Layanan Mandiri; null = tampilan bawaan.
     */
    public function aksiPermohonanWarga(PermohonanSurat $permohonan): ?string
    {
        return null;
    }

    /**
     * Beranda Layanan Mandiri: posisi permohonan jalur TTE untuk kartu "Permohonan surat terakhir";
     * null = tampilan bawaan (status permohonan inti).
     *
     * @return array{label: string, langkah: int, keterangan: string, unduh: ?string}|null
     */
    public function posisiPermohonanWarga(PermohonanSurat $permohonan): ?array
    {
        return null;
    }
}
