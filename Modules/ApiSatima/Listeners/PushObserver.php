<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul API Satima: API /api/satima/v1 untuk aplikasi Android (Pintu Desa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Listeners;

use App\Models\LogNotifikasiAdmin;
use App\Models\LogNotifikasiMandiri;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\ApiSatima\Services\PushSatima;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Teruskan notifikasi yang dicatat OpenSID (log_notifikasi_mandiri untuk warga, log_notifikasi_admin untuk pengguna)
 * ke aplikasi Android sebagai push, tanpa mengubah controller inti.
 */
class PushObserver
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
            } elseif ($log instanceof LogNotifikasiAdmin && ! $this->berwilayahTerbatas((int) $log->id_user)) {
                PushSatima::keStaf([(int) $log->id_user], $judul, $isi, $data);
            }
        } catch (Throwable $e) {
            log_message('error', 'Satima push: ' . $e->getMessage());
        }
    }

    /**
     * Kepala dusun (wilayah dibatasi) tidak ikut kabar bawaan kantor desa; mereka dikabari modul alur suratnya.
     */
    private function berwilayahTerbatas(int $userId): bool
    {
        return DB::table('user')->where('id', $userId)->where('batasi_wilayah', 1)->exists();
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
