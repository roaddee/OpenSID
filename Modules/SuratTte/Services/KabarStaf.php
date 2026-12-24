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

use App\Models\RefJabatan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Satu pintu kabar untuk perangkat desa: push aplikasi Android (PushAplikasi) + WhatsApp/email (PesanSatima).
 * Kegagalan satu kanal tidak menghentikan kanal lain maupun tindakan yang memicunya.
 */
class KabarStaf
{
    /**
     * @param list<int>                  $userId
     * @param array<string, scalar|null> $data   data push (tujuan layar aplikasi, surat_tte_id, ...)
     * @param string|null                $tautan alamat halaman web admin untuk WA/email
     */
    public static function kirim(array $userId, string $judul, string $isi, array $data = [], ?string $tautan = null): void
    {
        $userId = array_values(array_unique(array_filter(array_map('intval', $userId))));
        if ($userId === []) {
            return;
        }

        try {
            PushAplikasi::keStaf($userId, $judul, $isi, $data);
        } catch (Throwable $e) {
            log_message('error', 'SuratTte push: ' . $e->getMessage());
        }

        try {
            PesanSatima::keStaf($userId, $judul, $isi, $tautan);
        } catch (Throwable $e) {
            log_message('error', 'SuratTte WA/email: ' . $e->getMessage());
        }
    }

    /**
     * Akun aktif yang memegang menu ini dengan akses tertentu (b = baca, u = ubah, h = hapus).
     *
     * @return list<int>
     */
    public static function pemegangMenu(string $slug, string $akses = 'b'): array
    {
        return User::where('active', 1)->get()
            ->filter(static fn (User $user): bool => can($akses, $slug, user: $user))
            ->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * Buang akun berwilayah terbatas (kepala dusun) dari daftar penerima kabar "kantor desa": kabar bawaan OpenSID
     * (Permohonan Surat Baru, verifikasi surat) dan antrean admin. Kepala dusun hanya dikabari lewat alur surat TTE
     * untuk dusunnya sendiri (AlurSurat::beriTahuKadus / beriTahuKadusSelesai), bukan untuk semua surat desa.
     *
     * @param list<int> $userId
     *
     * @return list<int>
     */
    public static function tanpaKadus(array $userId): array
    {
        $userId = array_values(array_unique(array_filter(array_map('intval', $userId))));
        if ($userId === []) {
            return [];
        }

        $kadus = DB::table('user')->whereIn('id', $userId)->where('batasi_wilayah', 1)->pluck('id')
            ->map(static fn ($id): int => (int) $id)->all();

        return array_values(array_diff($userId, $kadus));
    }

    /**
     * Akun aktif milik pamong berjabatan kepala desa (perbekel), penanda tangan TTE di e-Surat.
     *
     * @return list<int>
     */
    public static function kades(): array
    {
        $jabatan = RefJabatan::getKades()?->id;
        if (! $jabatan) {
            return [];
        }

        return DB::table('user as u')
            ->join('tweb_desa_pamong as p', 'p.pamong_id', '=', 'u.pamong_id')
            ->where('u.active', 1)
            ->where('p.jabatan_id', $jabatan)
            ->where(static fn ($q) => $q->whereNull('p.pamong_status')->orWhere('p.pamong_status', 1))
            ->pluck('u.id')->map(static fn ($id): int => (int) $id)->all();
    }

    /** Alamat halaman admin (null bila helper CI tidak tersedia). */
    public static function tautan(string $rute, mixed $param = null): ?string
    {
        try {
            return function_exists('ci_route') ? (string) ci_route($rute, $param) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
