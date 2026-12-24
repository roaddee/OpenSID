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

namespace Modules\SuratTte\Http\Controllers\Api;

use App\Models\LogSurat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ApiSatima\Http\Controllers\Api\ApiController;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Services\AlurSurat;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * API warga: arsip surat ber-TTE. Hanya surat milik warga yang login (pemohon atau subjek surat).
 */
class SuratWargaController extends ApiController
{
    /**
     * Arsip surat ber-TTE milik warga (sebagai subjek atau pemohon), jalur online maupun offline.
     */
    public function daftarSurat(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);

        $daftar = SuratTte::tahap(Tahap::BER_TTE, Tahap::DIAMBIL)
            ->where(static fn ($q) => $q->where('id_pend', $warga->id_pend)->orWhere('id_pend_pemohon', $warga->id_pend))
            ->orderByDesc('tanggal_tte')
            ->get();

        $nama = DB::table('tweb_surat_format')->whereIn('id', $daftar->pluck('format_surat_id'))->pluck('nama', 'id');

        return $this->ok($daftar->map(fn (SuratTte $surat): array => [
            'id'          => $surat->id,
            'surat'       => $nama[$surat->format_surat_id] ?? null,
            'nomor'       => $surat->nomor,
            'tanggal_tte' => $this->tanggal($surat->tanggal_tte),
            'tahap'       => $surat->tahap->value,
            'diunduh'     => $surat->tahap === Tahap::DIAMBIL,
        ])->values());
    }

    public function unduh(Request $request, int $id): BinaryFileResponse
    {
        $warga = $this->akunWarga($request);
        $surat = SuratTte::where('id', $id)
            ->where(static fn ($q) => $q->where('id_pend', $warga->id_pend)->orWhere('id_pend_pemohon', $warga->id_pend))
            ->first();

        if (! $surat instanceof SuratTte || ! $surat->tahap->berTte()) {
            $this->gagal('Surat tidak ditemukan atau belum ber-TTE.', 404);
        }

        $nama   = $surat->berkas_tte ?: LogSurat::whereNull('deleted_at')->where('id', $surat->log_surat_id)->value('nama_surat');
        $berkas = $nama ? FCPATH . LOKASI_ARSIP . basename((string) $nama) : null;
        if (! $berkas || ! is_file($berkas)) {
            $this->gagal('Berkas surat tidak ditemukan. Hubungi admin desa.', 404);
        }

        (new AlurSurat())->diunduhWarga($surat, (int) $warga->id_pend);

        return response()->download($berkas, basename($berkas), ['Content-Type' => 'application/pdf']);
    }
}
