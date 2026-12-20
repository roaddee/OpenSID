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

namespace Modules\SuratTte\Services\Notifikasi;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Penyedia gateway WhatsApp. Untuk menambah penyedia baru: buat kelas yang menerapkan antarmuka ini, lalu daftarkan
 * kodenya di PesanSatima::GATEWAY_WA (pilihan di pengaturan ikut bertambah).
 *
 * $setelan berisi nilai pengaturan: token, secret, url, phone_id, template, bahasa (yang tidak dipakai penyedia
 * boleh diabaikan).
 */
interface GatewayWa
{
    /** Nama yang tampil di pengaturan dan halaman Notifikasi WA & Email. */
    public static function nama(): string;

    /**
     * Pesan bila setelan belum lengkap; null bila siap dipakai.
     *
     * @param array<string, string> $setelan
     */
    public function kurang(array $setelan): ?string;

    /**
     * @param array<string, string> $setelan
     * @param string                $nomor   format internasional tanpa +, mis. 6281234567890
     */
    public function permintaan(array $setelan, string $nomor, string $judul, string $isi, ?string $tautan): RequestInterface;

    /**
     * Lempar RuntimeException bila respons HTTP 2xx tetapi penyedia menyatakan gagal (mis. status false).
     */
    public function periksa(ResponseInterface $respon): void;

    /**
     * Pesan teks pribadi (bukan grup) dari data webhook pesan masuk penyedia ini.
     *
     * @param array<string, mixed> $data isi webhook (JSON atau form)
     *
     * @return list<array{nomor: string, teks: string}>
     */
    public function pesanMasuk(array $data): array;
}
