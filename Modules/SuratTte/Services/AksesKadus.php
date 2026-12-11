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

use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Collection;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Models\SuratTte;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Siapa kepala dusun untuk dusun mana, memakai pembatasan wilayah bawaan 2709
 * (`user.batasi_wilayah` + `user.akses_wilayah` berisi id tweb_wil_clusterdesa).
 *
 * Kepala dusun = pengguna aktif yang wilayahnya dibatasi, mencakup dusun itu, dan berhak ubah di menu
 * Antrean Kepala Dusun. Pengguna yang wilayahnya tidak dibatasi (admin/operator) melihat semua dusun,
 * tetapi hanya boleh memutus atas nama kadus bila dusun itu belum punya akun kadus.
 */
class AksesKadus
{
    /**
     * @var array<string, Collection<int, User>>
     */
    private array $kadusDusun = [];

    /**
     * Nama dusun yang boleh dilihat pengguna; null = tanpa batas (semua dusun).
     *
     * @return Collection<int, string>|null
     */
    public function dusunPengguna(?User $user): ?Collection
    {
        if (! $user instanceof User) {
            return collect();
        }

        if (! $user->batasi_wilayah) {
            return null;
        }

        $ids = array_filter(array_map('intval', (array) ($user->akses_wilayah ?? [])));
        if ($ids === []) {
            return collect();
        }

        return Wilayah::whereIn('id', $ids)->pluck('dusun')->filter()->unique()->values();
    }

    /**
     * Akun kepala dusun untuk dusun ini.
     *
     * @return Collection<int, User>
     */
    public function kadusUntukDusun(?string $dusun): Collection
    {
        if ($dusun === null || $dusun === '') {
            return collect();
        }

        // Login inti hanya memeriksa user.active (status grup tidak), dan grup bawaan kepala-dusun nonaktif secara
        // bawaan; jadi jangan pakai User::status() yang ikut menyaring status grup.
        return $this->kadusDusun[$dusun] ??= User::where('active', 1)->where('batasi_wilayah', 1)->get()
            ->filter(fn (User $user): bool => (bool) $this->dusunPengguna($user)?->contains($dusun)
                && can('u', ModulSeeder::SLUG_KADUS, user: $user))
            ->values();
    }

    public function bolehLihat(?User $user, SuratTte $surat): bool
    {
        $dusun = $this->dusunPengguna($user);

        return $dusun === null || ($surat->dusun !== null && $dusun->contains($surat->dusun));
    }

    /**
     * Boleh tidaknya pengguna memutus permohonan ini, dan apakah putusan itu atas nama kadus.
     *
     * @return array{0: bool, 1: bool, 2: string} [boleh, atas nama kadus, alasan bila tidak boleh]
     */
    public function bolehPutus(?User $user, SuratTte $surat): array
    {
        if (! $user instanceof User || ! can('u', ModulSeeder::SLUG_KADUS, user: $user)) {
            return [false, false, 'Anda tidak berhak memutus permohonan kepala dusun.'];
        }

        $dusun = $this->dusunPengguna($user);
        if ($dusun !== null) {
            return $surat->dusun !== null && $dusun->contains($surat->dusun)
                ? [true, false, '']
                : [false, false, 'Permohonan ini bukan dari dusun Anda.'];
        }

        if ($this->kadusUntukDusun($surat->dusun)->isNotEmpty()) {
            return [false, false, 'Dusun ' . $surat->dusun . ' sudah punya akun kepala dusun; permohonan diputus oleh kepala dusun.'];
        }

        return [true, true, ''];
    }

    /**
     * Arsip ber-TTE: kadus dusun penentu (mis. lokasi usaha) DAN kadus dusun domisili warga (subjek atau pemohon)
     * boleh melihat dan mengunduh.
     */
    public function bolehLihatArsip(?User $user, SuratTte $surat): bool
    {
        $query = SuratTte::where('satima_surat_tte.id', $surat->id);

        return $this->saringArsip($query, $user)->exists();
    }

    /**
     * Saring query arsip satima_surat_tte: dusun penentu atau dusun domisili subjek/pemohon termasuk dusun pengguna.
     * Domisili dibaca lewat query builder (bukan model Penduduk) supaya tidak ikut tersaring AccessWilayahScope.
     */
    public function saringArsip($query, ?User $user)
    {
        $dusun = $this->dusunPengguna($user);
        if ($dusun === null) {
            return $query;
        }

        $daftar = $dusun->all() ?: [''];

        return $query->where(static function ($q) use ($daftar): void {
            $q->whereIn('satima_surat_tte.dusun', $daftar)
                ->orWhereExists(static function ($sub) use ($daftar): void {
                    $sub->selectRaw('1')
                        ->from('tweb_penduduk as dom_p')
                        ->join('tweb_wil_clusterdesa as dom_w', 'dom_w.id', '=', 'dom_p.id_cluster')
                        ->where(static function ($w): void {
                            $w->whereColumn('dom_p.id', 'satima_surat_tte.id_pend')
                                ->orWhereColumn('dom_p.id', 'satima_surat_tte.id_pend_pemohon');
                        })
                        ->whereIn('dom_w.dusun', $daftar);
                });
        });
    }

    /**
     * Saring query satima_surat_tte menurut dusun pengguna.
     */
    public function saring($query, ?User $user)
    {
        $dusun = $this->dusunPengguna($user);

        return $dusun === null ? $query : $query->whereIn('satima_surat_tte.dusun', $dusun->all() ?: ['']);
    }
}
