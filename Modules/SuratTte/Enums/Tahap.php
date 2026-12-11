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


namespace Modules\SuratTte\Enums;

use App\Models\PermohonanSurat;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tahap surat di jalur e-Surat kabupaten (kolom satima_surat_tte.tahap).
 *
 * Sumber kebenaran alur ini. Status bawaan permohonan_surat.status hanya diselaraskan
 * ({@see self::statusPermohonan()}), tidak pernah diberi nilai baru.
 */
enum Tahap: string
{
    case MENUNGGU_KADUS = 'menunggu_kadus';
    case DITOLAK_KADUS  = 'ditolak_kadus';
    case ANTREAN_ADMIN  = 'antrean_admin';
    case SIAP_TTE       = 'siap_tte';
    case DIKIRIM_TTE    = 'dikirim_tte';
    case BER_TTE        = 'ber_tte';
    case DIAMBIL        = 'diambil';
    case DIBATALKAN     = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU_KADUS => 'Menunggu Kepala Dusun',
            self::DITOLAK_KADUS  => 'Ditolak Kepala Dusun',
            self::ANTREAN_ADMIN  => 'Antrean Admin',
            self::SIAP_TTE       => 'Siap TTE',
            self::DIKIRIM_TTE    => 'Dikirim ke e-Surat',
            self::BER_TTE        => 'Ber-TTE',
            self::DIAMBIL        => 'Sudah Diambil',
            self::DIBATALKAN     => 'Dibatalkan',
        };
    }

    /**
     * Nilai permohonan_surat.status bawaan yang diselaraskan dengan tahap ini.
     */
    public function statusPermohonan(): int
    {
        return match ($this) {
            self::DITOLAK_KADUS                       => PermohonanSurat::BELUM_LENGKAP,
            self::MENUNGGU_KADUS, self::ANTREAN_ADMIN => PermohonanSurat::SEDANG_DIPERIKSA,
            self::SIAP_TTE, self::DIKIRIM_TTE         => PermohonanSurat::MENUNGGU_TANDA_TANGAN,
            self::BER_TTE                             => PermohonanSurat::SIAP_DIAMBIL,
            self::DIAMBIL                             => PermohonanSurat::SUDAH_DIAMBIL,
            self::DIBATALKAN                          => PermohonanSurat::DIBATALKAN,
        };
    }

    /**
     * Tahap yang sudah punya PDF ber-TTE (boleh diunduh warga dan kadus).
     */
    public function berTte(): bool
    {
        return in_array($this, [self::BER_TTE, self::DIAMBIL], true);
    }

    /**
     * Posisi surat untuk warga (Layanan Mandiri dan API): label singkat, langkah 1–4, dan keterangan.
     *
     * @return array{label: string, langkah: int, keterangan: string}
     */
    public function posisiWarga(?string $dusun = null, ?string $alasan = null): array
    {
        $dusun = $dusun ? ' ' . $dusun : '';

        [$label, $langkah, $keterangan] = match ($this) {
            self::MENUNGGU_KADUS              => ['Di Kepala Dusun', 1, 'Menunggu persetujuan Kepala Dusun' . $dusun . '.'],
            self::DITOLAK_KADUS               => ['Lengkapi Surat', 1, 'Ditolak Kepala Dusun' . $dusun . ': ' . ($alasan ?: '-') . '. Perbaiki lalu ajukan kembali.'],
            self::ANTREAN_ADMIN               => ['Diperiksa Admin', 2, 'Disetujui Kepala Dusun' . $dusun . ', sedang diperiksa admin desa.'],
            self::SIAP_TTE, self::DIKIRIM_TTE => ['Proses TTE', 3, 'Surat sudah bernomor dan sedang ditandatangani elektronik lewat e-Surat kabupaten.'],
            self::BER_TTE                     => ['Siap Diunduh', 4, 'Surat sudah ditandatangani elektronik. Silakan unduh.'],
            self::DIAMBIL                     => ['Sudah Diunduh', 4, 'Surat sudah ditandatangani elektronik dan sudah diunduh.'],
            self::DIBATALKAN                  => ['Dibatalkan', 0, 'Permohonan dibatalkan.'],
        };

        return ['label' => $label, 'langkah' => $langkah, 'keterangan' => $keterangan];
    }

    /**
     * @return array<string, string> nilai => label
     */
    public static function all(): array
    {
        $daftar = [];

        foreach (self::cases() as $tahap) {
            $daftar[$tahap->value] = $tahap->label();
        }

        return $daftar;
    }
}
