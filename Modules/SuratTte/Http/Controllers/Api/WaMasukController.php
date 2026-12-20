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

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\SuratTte\Services\Notifikasi\DaftarWa;
use Modules\SuratTte\Services\Notifikasi\GatewayWa;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Webhook pesan WhatsApp masuk dari gateway (Fonnte, Wablas, WhatsApp Cloud API): perintah DAFTAR (warga) dan
 * SETUJU/TOLAK (kadus/operator). Alamatnya memuat kunci rahasia (setelan satima_notif_wa_kunci_masuk) karena
 * penyedia tidak menandatangani kirimannya. Selalu menjawab 200 dengan cepat; balasan WA dikirim saat skrip selesai.
 */
class WaMasukController extends Controller
{
    public function terima(Request $request, string $kunci): Response
    {
        $benar = DaftarWa::kunciMasuk();
        if ($benar === '' || ! hash_equals($benar, $kunci)) {
            return response()->json(['message' => 'Tidak ditemukan.'], 404);
        }

        // Verifikasi webhook WhatsApp Cloud API (Meta): verify token = kunci yang sama.
        if ($request->isMethod('get')) {
            if ($request->query('hub_mode') === 'subscribe' && hash_equals($benar, (string) $request->query('hub_verify_token'))) {
                return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
            }

            return response()->json(['status' => true, 'message' => 'Webhook WA desa siap.']);
        }

        $gateway = PesanSatima::gatewayWa();
        if (! $gateway instanceof GatewayWa || PesanSatima::waBelumSiap() !== null) {
            return response()->json(['status' => true, 'diproses' => 0]);
        }

        $data = $request->json()->all();
        if ($data === []) {
            $data = $request->all();
        }

        $diproses = 0;
        foreach ($gateway->pesanMasuk(is_array($data) ? $data : []) as $pesan) {
            try {
                if (DaftarWa::proses($pesan['nomor'], $pesan['teks']) !== null) {
                    $diproses++;
                }
            } catch (Throwable $e) {
                logger()->error('SuratTte WA masuk: ' . $e->getMessage());
            }
        }

        return response()->json(['status' => true, 'diproses' => $diproses]);
    }
}
