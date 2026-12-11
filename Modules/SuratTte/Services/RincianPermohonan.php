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

use App\Models\PermohonanSurat;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Models\SuratTte;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Rincian permohonan untuk halaman kadus dan API: isian berlabel, syarat, dan data pemohon.
 */
class RincianPermohonan
{
    /**
     * Isian form permohonan dengan label dari kode isian format surat.
     *
     * @return array<string, string> label => nilai
     */
    public static function isianTerbaca(?string $kodeIsian, array $isianForm): array
    {
        $hasil = [];

        foreach ((array) json_decode((string) $kodeIsian) as $item) {
            if (empty($item->nama)) {
                continue;
            }

            $kunci = IsianFormat::kunci((string) $item->nama);
            if (array_key_exists($kunci, $isianForm) && is_scalar($isianForm[$kunci])) {
                $hasil[$item->nama] = (string) $isianForm[$kunci];
            }
        }

        return $hasil;
    }

    /**
     * @return list<array{nama: string, dokumen: string, dokumen_id: int|null}>
     */
    public static function syarat(?PermohonanSurat $permohonan): array
    {
        $hasil = [];

        foreach ((array) ($permohonan->syarat ?? []) as $refSyaratId => $dokumenId) {
            $berkas  = $dokumenId == '-1' ? null : self::dokumenSyarat($permohonan, (int) $dokumenId);
            $hasil[] = [
                'nama'       => (string) DB::table('ref_syarat_surat')->where('ref_syarat_id', $refSyaratId)->value('ref_syarat_nama'),
                'dokumen'    => $dokumenId == '-1' ? 'Bawa bukti fisik ke Kantor Desa' : (string) DB::table('dokumen')->where('id', $dokumenId)->value('nama'),
                'dokumen_id' => $berkas ? (int) $dokumenId : null,
            ];
        }

        return $hasil;
    }

    /**
     * Berkas dokumen syarat (path absolut) bila dokumen itu memang dipilih sebagai syarat permohonan ini dan milik
     * pemohon; selain itu null. Dipakai kadus (web & API) untuk melihat syarat yang diunggah warga.
     */
    public static function dokumenSyarat(?PermohonanSurat $permohonan, int $dokumenId): ?string
    {
        if (! $permohonan || $dokumenId <= 0) {
            return null;
        }

        $dipilih = array_map('intval', array_values((array) ($permohonan->syarat ?? [])));
        if (! in_array($dokumenId, $dipilih, true)) {
            return null;
        }

        $satuan = DB::table('dokumen')->where('id', $dokumenId)->where('id_pend', $permohonan->id_pemohon)->value('satuan');
        $berkas = $satuan ? FCPATH . LOKASI_DOKUMEN . basename((string) $satuan) : null;

        return $berkas && is_file($berkas) ? $berkas : null;
    }

    /**
     * Data pemohon (subjek) tanpa global scope wilayah, terbatas kolom yang perlu.
     */
    public static function pemohon(SuratTte $surat): ?object
    {
        return DB::table('tweb_penduduk as p')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->where('p.id', $surat->id_pend)
            ->first(['p.nama', 'p.nik', 'p.alamat_sekarang', 'w.dusun', 'w.rw', 'w.rt']);
    }
}
