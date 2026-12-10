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
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Models\SuratTteFormat;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Implementasi TitikSurat milik modul, dipasang lewat container hanya bila alur surat TTE aktif.
 *
 * M1 baru mengisi penentuan jalur per format surat. Titik lain (cetak, antrean admin, permohonan,
 * nomor, arsip warga) masih mewarisi perilaku bawaan sampai tahap M2–M5.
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
}
