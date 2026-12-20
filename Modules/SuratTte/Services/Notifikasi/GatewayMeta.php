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
 * WhatsApp Cloud API resmi Meta: POST https://graph.facebook.com/{versi}/{phone_number_id}/messages, Bearer token.
 *
 * Pesan yang dimulai bisnis (di luar jendela 24 jam setelah penerima mengirim pesan) WAJIB memakai template yang
 * sudah disetujui Meta. Template yang diharapkan: kategori Utility, bahasa Indonesia (id), isi dengan dua variabel,
 * misalnya "*{{1}}*\n{{2}}" ({{1}} = judul, {{2}} = isi + tautan). Bila nama template dikosongkan, dikirim pesan
 * teks biasa (hanya sampai bila penerima baru saja mengirim pesan ke nomor desa).
 */
class GatewayMeta implements GatewayWa
{
    public const VERSI = 'v26.0';

    public static function nama(): string
    {
        return 'WhatsApp Cloud API (Meta)';
    }

    public function kurang(array $setelan): ?string
    {
        if (trim($setelan['token'] ?? '') === '') {
            return 'Access token WhatsApp Cloud API belum diisi.';
        }

        return preg_match('/^\d{5,}$/', trim($setelan['phone_id'] ?? '')) ? null : 'Phone number ID WhatsApp Cloud API belum diisi.';
    }

    public function permintaan(array $setelan, string $nomor, string $judul, string $isi, ?string $tautan): RequestInterface
    {
        $template = trim($setelan['template'] ?? '');
        $pesan    = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $nomor];

        if ($template === '') {
            $pesan += ['type' => 'text', 'text' => ['preview_url' => false, 'body' => PesanSatima::teksWa($judul, $isi, $tautan)]];
        } else {
            $pesan += ['type' => 'template', 'template' => [
                'name'       => $template,
                'language'   => ['code' => trim($setelan['bahasa'] ?? '') ?: 'id'],
                'components' => [[
                    'type'       => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => self::variabel($judul, 60)],
                        ['type' => 'text', 'text' => self::variabel($isi . ($tautan ? ' ' . $tautan : ''), 900)],
                    ],
                ]],
            ]];
        }

        return new Request('POST', 'https://graph.facebook.com/' . self::VERSI . '/' . rawurlencode(trim($setelan['phone_id'])) . '/messages', [
            'Authorization' => 'Bearer ' . trim($setelan['token']),
            'Content-Type'  => 'application/json',
        ], json_encode($pesan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function periksa(ResponseInterface $respon): void
    {
        $json = json_decode((string) $respon->getBody(), true);
        if (! is_array($json) || empty($json['messages'][0]['id'])) {
            throw new RuntimeException('WhatsApp Cloud API: ' . (is_array($json) ? (string) ($json['error']['message'] ?? 'gagal') : 'respons tidak dikenal'));
        }
    }

    /** Variabel template tidak boleh memuat baris baru, tab, atau lebih dari 4 spasi berurutan. */
    private static function variabel(string $teks, int $maks): string
    {
        $teks = trim(preg_replace('/\s+/u', ' ', $teks));

        return mb_substr($teks !== '' ? $teks : '-', 0, $maks);
    }

    /**
     * Webhook WhatsApp Cloud API: entry[].changes[].value.messages[] bertipe text (from, text.body).
     */
    public function pesanMasuk(array $data): array
    {
        $hasil = [];
        foreach ((array) ($data['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                foreach ((array) ($change['value']['messages'] ?? []) as $pesan) {
                    if (($pesan['type'] ?? '') === 'text' && ! empty($pesan['from']) && isset($pesan['text']['body'])) {
                        $hasil[] = ['nomor' => (string) $pesan['from'], 'teks' => (string) $pesan['text']['body']];
                    }
                }
            }
        }

        return $hasil;
    }
}
