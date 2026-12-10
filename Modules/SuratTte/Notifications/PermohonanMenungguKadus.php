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


namespace Modules\SuratTte\Notifications;

use App\Notifications\BaseNotification;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Models\SuratTte;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Notifikasi (lonceng admin) untuk kepala dusun: ada permohonan baru dari dusunnya.
 */
class PermohonanMenungguKadus extends BaseNotification
{
    private readonly string $namaSurat;
    private readonly string $namaPemohon;

    public function __construct(private readonly SuratTte $surat)
    {
        $this->namaSurat   = (string) DB::table('tweb_surat_format')->where('id', $surat->format_surat_id)->value('nama');
        $this->namaPemohon = (string) DB::table('tweb_penduduk')->where('id', $surat->id_pend)->value('nama');
    }

    public function getNotificationSlug(): string
    {
        return 'surat';
    }

    public function getTitle(): string
    {
        return 'Permohonan Menunggu Kepala Dusun';
    }

    public function getMessage(): string
    {
        return "Permohonan surat {$this->namaSurat} dari {$this->namaPemohon} (dusun {$this->surat->dusun}) menunggu persetujuan Anda";
    }

    public function getUrl(): string
    {
        return ci_route('surat_tte_kadus.detail', $this->surat->id);
    }

    public function getData(): array
    {
        return [
            'surat_tte_id'  => $this->surat->id,
            'permohonan_id' => $this->surat->permohonan_id,
            'penduduk_nama' => $this->namaPemohon,
        ];
    }
}
