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

use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Fonnte (https://fonnte.com): POST https://api.fonnte.com/send, header Authorization = token perangkat.
 * Respons HTTP 200 juga untuk kegagalan; keberhasilan ditandai "status": true.
 */
class GatewayFonnte implements GatewayWa
{
    public const URL = 'https://api.fonnte.com/send';

    public static function nama(): string
    {
        return 'Fonnte';
    }

    public function kurang(array $setelan): ?string
    {
        return trim($setelan['token'] ?? '') === '' ? 'Token perangkat Fonnte belum diisi.' : null;
    }

    public function permintaan(array $setelan, string $nomor, string $judul, string $isi, ?string $tautan): RequestInterface
    {
        $body = http_build_query([
            'target'      => $nomor,
            'message'     => PesanSatima::teksWa($judul, $isi, $tautan),
            'countryCode' => '62',
        ]);

        return new Request('POST', self::URL, [
            'Authorization' => trim($setelan['token']),
            'Content-Type'  => 'application/x-www-form-urlencoded',
            'Accept'        => 'application/json',
        ], $body);
    }

    public function periksa(ResponseInterface $respon): void
    {
        $json = json_decode((string) $respon->getBody(), true);
        if (! is_array($json) || ($json['status'] ?? false) !== true) {
            throw new RuntimeException('Fonnte: ' . (is_array($json) ? (string) ($json['reason'] ?? $json['detail'] ?? 'gagal') : 'respons tidak dikenal'));
        }
    }

    /**
     * Webhook Fonnte (JSON): sender = nomor pengirim, message = teks; pesan grup memuat member atau sender ...@g.us.
     */
    public function pesanMasuk(array $data): array
    {
        $nomor = (string) ($data['sender'] ?? '');
        $teks  = (string) ($data['message'] ?? $data['text'] ?? '');
        if ($nomor === '' || $teks === '' || ! empty($data['member']) || ! empty($data['isgroup']) || str_contains($nomor, '@g.us') || str_contains($nomor, '-')) {
            return [];
        }

        return [['nomor' => $nomor, 'teks' => $teks]];
    }
}
