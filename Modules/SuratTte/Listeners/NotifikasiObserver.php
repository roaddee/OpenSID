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
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Teruskan notifikasi yang dicatat OpenSID (log_notifikasi_mandiri untuk warga, log_notifikasi_admin untuk pengguna)
 * lewat WhatsApp/email (PesanSatima): pengguna ke WA/email, warga ke WA nomor telepon data penduduk. Semua sumber inti
 * (permohonan surat, balasan pesan, surat siap diambil/ber-TTE) dan modul tertangkap tanpa mengubah controller inti.
 * Push ke aplikasi Android untuk notifikasi yang sama dikirim Modules/ApiSatima (PushObserver).
 */
class NotifikasiObserver
{
    /** Kirim hanya setelah transaksi berhasil disimpan. */
    public bool $afterCommit = true;

    public function created(Model $log): void
    {
        try {
            $judul = (string) ($log->judul ?? '');
            $isi   = (string) ($log->isi ?? '');

            if ($log instanceof LogNotifikasiMandiri) {
                PesanSatima::keWarga((int) $log->id_user_mandiri, $judul, $isi, PesanSatima::tautanWarga((string) ($log->payload ?? '')));
            } elseif ($log instanceof LogNotifikasiAdmin) {
                // Kepala dusun (wilayah dibatasi) tidak ikut kabar bawaan kantor desa; mereka dikabari alur TTE dusunnya.
                PesanSatima::keStaf(KabarStaf::tanpaKadus([(int) $log->id_user]), $judul, $isi, self::tautanAdmin((string) ($log->payload ?? '')));
            }
        } catch (Throwable $e) {
            log_message('error', 'SuratTte WA/email: ' . $e->getMessage());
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
}
