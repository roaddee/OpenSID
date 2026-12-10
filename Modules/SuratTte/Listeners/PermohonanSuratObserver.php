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


namespace Modules\SuratTte\Listeners;

use App\Models\PermohonanSurat;
use App\Satima\SuratTte\TitikSurat;
use Modules\SuratTte\Services\AlurSurat;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Menyambungkan permohonan surat bawaan ke alur surat TTE lewat event Eloquent, sehingga semua sumber
 * permohonan (Layanan Mandiri, Anjungan, API) tertangkap tanpa mengubah controller inti.
 *
 * Kegagalan di sini dicatat saja: permohonan warga yang sudah tersimpan tidak boleh ikut gagal.
 */
class PermohonanSuratObserver
{
    public function created(PermohonanSurat $permohonan): void
    {
        if ((int) $permohonan->status !== PermohonanSurat::SEDANG_DIPERIKSA || ! $this->jalurTte($permohonan)) {
            return;
        }

        $this->aman(static fn () => (new AlurSurat())->permohonanMasuk($permohonan));
    }

    public function updated(PermohonanSurat $permohonan): void
    {
        if (! $permohonan->wasChanged('status') || ! $this->jalurTte($permohonan)) {
            return;
        }

        $lama = (int) $permohonan->getOriginal('status');
        $baru = (int) $permohonan->status;

        if ($lama === PermohonanSurat::BELUM_LENGKAP && $baru === PermohonanSurat::SEDANG_DIPERIKSA) {
            $this->aman(static fn () => (new AlurSurat())->ajukanUlang($permohonan));
        } elseif ($baru === PermohonanSurat::DIBATALKAN) {
            $this->aman(static fn () => (new AlurSurat())->permohonanDibatalkan($permohonan));
        }
    }

    private function jalurTte(PermohonanSurat $permohonan): bool
    {
        try {
            return TitikSurat::pakai()->jalurTte((int) $permohonan->id_surat);
        } catch (Throwable) {
            return false;
        }
    }

    private function aman(callable $aksi): void
    {
        try {
            $aksi();
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: gagal memproses permohonan surat: ' . $e->getMessage());
        }
    }
}
