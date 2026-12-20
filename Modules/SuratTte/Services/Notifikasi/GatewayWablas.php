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
 * Wablas (https://wablas.com): POST {server}/api/send-message, header Authorization = TOKEN.SECRET_KEY.
 * Alamat server berbeda per akun (mis. https://deu.wablas.com, https://solo.wablas.com).
 */
class GatewayWablas implements GatewayWa
{
    public static function nama(): string
    {
        return 'Wablas';
    }

    public function kurang(array $setelan): ?string
    {
        if (trim($setelan['token'] ?? '') === '') {
            return 'Token Wablas belum diisi.';
        }

        return self::server($setelan) === null ? 'Alamat server Wablas belum diisi (mis. https://deu.wablas.com).' : null;
    }

    public function permintaan(array $setelan, string $nomor, string $judul, string $isi, ?string $tautan): RequestInterface
    {
        $kunci = trim($setelan['token']);
        $rahasia = trim($setelan['secret'] ?? '');
        if ($rahasia !== '' && ! str_contains($kunci, '.')) {
            $kunci .= '.' . $rahasia;
        }

        return new Request('POST', self::server($setelan) . '/api/send-message', [
            'Authorization' => $kunci,
            'Content-Type'  => 'application/x-www-form-urlencoded',
            'Accept'        => 'application/json',
        ], http_build_query([
            'phone'   => $nomor,
            'message' => mb_substr(PesanSatima::teksWa($judul, $isi, $tautan), 0, 1024),
        ]));
    }

    public function periksa(ResponseInterface $respon): void
    {
        $json = json_decode((string) $respon->getBody(), true);
        if (! is_array($json) || ($json['status'] ?? false) !== true) {
            throw new RuntimeException('Wablas: ' . (is_array($json) ? (string) ($json['message'] ?? 'gagal') : 'respons tidak dikenal'));
        }
    }

    private static function server(array $setelan): ?string
    {
        $url = rtrim(trim($setelan['url'] ?? ''), '/');
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        return preg_replace('#/api(/.*)?$#i', '', $url);
    }

    /**
     * Webhook Wablas (JSON/form): phone = nomor pengirim, message = teks, isGroup untuk grup, isFromMe untuk pesan
     * keluar milik perangkat sendiri. (sender pada Wablas = nomor perangkat, bukan pengirim.)
     */
    public function pesanMasuk(array $data): array
    {
        $nomor  = (string) ($data['phone'] ?? '');
        $teks   = (string) ($data['message'] ?? '');
        $benar  = static fn ($v): bool => in_array($v, [true, 1, '1', 'true'], true);
        if ($nomor === '' || $teks === '' || $benar($data['isGroup'] ?? false) || $benar($data['isFromMe'] ?? false) || $benar($data['fromMe'] ?? false) || str_contains($nomor, '@g.us')) {
            return [];
        }

        return [['nomor' => $nomor, 'teks' => $teks]];
    }
}
