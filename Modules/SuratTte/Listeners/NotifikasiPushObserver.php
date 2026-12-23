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

use App\Models\LogNotifikasiAdmin;
use App\Models\LogNotifikasiMandiri;
use Illuminate\Database\Eloquent\Model;
use Modules\SuratTte\Services\KabarStaf;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Modules\SuratTte\Services\PushSatima;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Teruskan notifikasi yang dicatat OpenSID (log_notifikasi_mandiri untuk warga, log_notifikasi_admin untuk
 * pengguna) ke aplikasi Android Satima sebagai push, dan lewat WhatsApp/email (PesanSatima): pengguna ke WA/email,
 * warga ke WA nomor telepon data penduduk (warga yang memakai Layanan Mandiri lewat browser). Semua sumber inti
 * (permohonan surat, balasan pesan, surat siap diambil/ber-TTE) dan modul tertangkap tanpa mengubah controller inti.
 */
class NotifikasiPushObserver
{
    /** Kirim hanya setelah transaksi berhasil disimpan. */
    public bool $afterCommit = true;

    public function created(Model $log): void
    {
        try {
            $judul = (string) ($log->judul ?? '');
            $isi   = (string) ($log->isi ?? '');
            $data  = ['tujuan' => self::tujuan((string) ($log->payload ?? ''), $judul), 'payload' => (string) ($log->payload ?? '')];

            if ($log instanceof LogNotifikasiMandiri) {
                PushSatima::keWarga((int) $log->id_user_mandiri, $judul, $isi, $data);

                try {
                    PesanSatima::keWarga((int) $log->id_user_mandiri, $judul, $isi, PesanSatima::tautanWarga((string) ($log->payload ?? '')));
                } catch (Throwable $e) {
                    log_message('error', 'SuratTte WA warga: ' . $e->getMessage());
                }
            } elseif ($log instanceof LogNotifikasiAdmin) {
                // Push + WhatsApp/email (pengguna iPhone atau tanpa aplikasi tetap mendapat kabar).
                // Kepala dusun (wilayah dibatasi) tidak ikut kabar bawaan kantor desa; mereka dikabari alur TTE dusunnya.
                KabarStaf::kirim(KabarStaf::tanpaKadus([(int) $log->id_user]), $judul, $isi, $data, self::tautanAdmin((string) ($log->payload ?? '')));
            }
        } catch (Throwable $e) {
            log_message('error', 'SuratTte push: ' . $e->getMessage());
        }
    }

    /**
     * Halaman web admin untuk tautan WA/email dari payload notifikasi inti (mis. /permohonan/mandiri/periksa/12).
     */
    public static function tautanAdmin(string $payload): ?string
    {
        if (preg_match('#^https?://#i', $payload)) {
            return $payload;
        }

        return match (true) {
            str_contains($payload, 'permohonan') => KabarStaf::tautan('permohonan_surat_admin'),
            str_contains($payload, 'pesan')      => KabarStaf::tautan('mailbox'),
            default                              => KabarStaf::tautan('/'),
        };
    }

    /**
     * Layar aplikasi yang dibuka saat notifikasi diketuk: surat (bawaan) atau pesan.
     */
    public static function tujuan(string $payload, string $judul): string
    {
        $teks = strtolower($payload . ' ' . $judul);

        return match (true) {
            str_contains($teks, 'pesan') || str_contains($teks, 'kotak') => 'pesan',
            str_contains($teks, 'pengaduan')                              => 'pengaduan',
            default                                                       => 'surat',
        };
    }
}
