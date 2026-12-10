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


namespace Modules\SuratTte\Services;

use App\Satima\SuratTte\TitikSurat;
use Illuminate\Contracts\Database\Query\Builder;
use Modules\SuratTte\Enums\Tahap;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Models\SuratTteFormat;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Implementasi TitikSurat milik modul, dipasang lewat container hanya bila alur surat TTE aktif.
 *
 * Terisi: penentuan jalur per format surat (M1), saringan antrean admin C5 (M2). Titik lain (cetak,
 * permohonan, nomor, arsip warga) masih mewarisi perilaku bawaan sampai tahap M3–M5.
 */
class TitikSuratModul extends TitikSurat
{
    /**
     * @var array<int, bool>
     */
    private array $jalur = [];

    /**
     * Apakah modul boleh mengganti titik bawaan: setelan aktif dan tabel modul sudah dimigrasi.
     */
    public static function bolehAktif(): bool
    {
        try {
            return (bool) setting('satima_surat_tte_aktif') && Schema::hasTable('satima_surat_tte_format');
        } catch (Throwable) {
            return false; // sebelum instalasi / koneksi DB belum siap
        }
    }

    public function aktif(): bool
    {
        return true;
    }

    public function jalurTte(?int $formatSuratId): bool
    {
        if (! $formatSuratId) {
            return false;
        }

        return $this->jalur[$formatSuratId] ??= SuratTteFormat::aktif()->where('format_surat_id', $formatSuratId)->exists();
    }

    /**
     * C5: permohonan yang masih menunggu keputusan kepala dusun tidak tampil di antrean admin.
     */
    public function saringAntreanAdmin(Builder $query): Builder
    {
        return $query->whereNotExists(static function ($sub): void {
            $sub->selectRaw('1')
                ->from('satima_surat_tte')
                ->whereColumn('satima_surat_tte.permohonan_id', 'permohonan_surat.id')
                ->where('satima_surat_tte.tahap', Tahap::MENUNGGU_KADUS->value);
        });
    }
}
