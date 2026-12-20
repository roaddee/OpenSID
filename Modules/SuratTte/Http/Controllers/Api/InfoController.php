<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 1): identitas desa & info aplikasi (tanpa login).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\SuratTte\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Modules\SuratTte\Services\Notifikasi\DaftarWa;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Modules\SuratTte\Services\TitikSuratModul;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Layar "Tentang Aplikasi" dan layar masuk: siapa desanya, versi server, fitur apa yang aktif.
 */
class InfoController extends ApiController
{
    /**
     * Versi kontrak API. Naik minor bila ada endpoint baru (tahap 1 = 1.1), naik mayor bila ada perubahan yang
     * memutus aplikasi lama. 1.2 = tahap 2 (informasi desa).
     */
    public const VERSI_API = '1.6';

    public function info(): JsonResponse
    {
        $desa = identitas();

        return $this->ok([
            'desa' => [
                'nama'          => $desa->nama_desa ?? null,
                'kode'          => $desa->kode_desa ?? null,
                'kecamatan'     => $desa->nama_kecamatan ?? null,
                'kabupaten'     => $desa->nama_kabupaten ?? null,
                'provinsi'      => $desa->nama_propinsi ?? null,
                'kode_pos'      => $desa->kode_pos ?? null,
                'alamat_kantor' => $desa->alamat_kantor ?? null,
                'email'         => $desa->email_desa ?? null,
                'telepon'       => $desa->telepon ?? null,
                'website'       => $desa->website ?? null,
                'kepala_desa'   => $desa->nama_kepala_desa ?? null,
                'logo'          => $desa->url_logo ?? null,
                'kantor'        => $desa->url_kantor_desa ?? null,
                'lat'           => $desa->lat ?? null,
                'lng'           => $desa->lng ?? null,
                'sebutan_desa'  => setting('sebutan_desa') ?: 'Desa',
                'sebutan_dusun' => setting('sebutan_dusun') ?: 'Dusun',
            ],
            'server' => [
                'versi_opensid' => defined('VERSION') ? VERSION : null,
                'versi_api'     => self::VERSI_API,
            ],
            'fitur' => [
                'surat_tte' => TitikSuratModul::bolehAktif(),
            ],
            // 1.6: pendaftaran Layanan Mandiri lewat WA desa (tombol "Belum punya akun?" di aplikasi). null = belum diisi.
            'daftar_wa' => DaftarWa::aktif() && PesanSatima::waBelumSiap() === null ? DaftarWa::tautanDaftar() : null,
            'pilihan_penilaian' => collect(unserialize(NILAI_PENDAPAT))
                ->map(static fn (string $nama, int $id): array => ['id' => $id, 'nama' => $nama])
                ->values(),
        ]);
    }
}
