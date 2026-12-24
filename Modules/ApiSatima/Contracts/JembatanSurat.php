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

namespace Modules\ApiSatima\Contracts;

use App\Models\PermohonanSurat;
use Illuminate\Support\Collection;
use Modules\ApiSatima\Models\ApiStaf;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Sambungan API ke modul alur surat tambahan (mis. Modules/SuratTte: kepala dusun + e-Surat kabupaten).
 *
 * Bawaannya {@see \Modules\ApiSatima\Services\TanpaJembatanSurat}: desa memakai alur surat standar OpenSID. Modul lain
 * menggantinya lewat $app->extend(JembatanSurat::class, ...), sehingga modul API tidak bergantung pada modul itu.
 */
interface JembatanSurat
{
    /**
     * Alur surat tambahan sedang dipakai desa ini.
     */
    public function aktif(): bool;

    /**
     * Peran persuratan akun perangkat di aplikasi (kadus, admin, arsip).
     *
     * @return list<string>
     */
    public function peran(ApiStaf $user): array;

    /**
     * Jumlah surat yang menunggu tindakan akun ini; null bila tidak ada.
     *
     * @return array<string, int>|null
     */
    public function ringkasanBeranda(ApiStaf $user): ?array;

    /**
     * ID format surat yang melewati alur tambahan.
     *
     * @return list<int>
     */
    public function idFormat(): array;

    /**
     * Kode isian yang diisi perangkat desa, jadi tidak ditampilkan ke warga.
     *
     * @return list<string>
     */
    public function kodeTanpaWarga(): array;

    /**
     * Keadaan permohonan di alur tambahan, dengan kunci id permohonan. Permohonan alur standar tidak ikut.
     *
     * @param Collection<int, PermohonanSurat> $permohonan
     *
     * @return array<int, array{surat_tte_id: int, tahap: string, posisi: array{label: string, langkah: int, keterangan: string}, dusun: ?string, nomor: ?string, tanggal_tte: mixed, bisa_dibatalkan: bool, bisa_diunduh: bool}>
     */
    public function keadaan(Collection $permohonan): array;

    /**
     * Riwayat satu permohonan di alur tambahan, terurut.
     *
     * @return list<array{aksi: string, ke: ?string, waktu: mixed}>
     */
    public function riwayat(int $permohonanId): array;

    /**
     * Ajakan mendaftar Layanan Mandiri lewat WA desa; null bila tidak tersedia.
     */
    public function daftarWa(): mixed;
}
