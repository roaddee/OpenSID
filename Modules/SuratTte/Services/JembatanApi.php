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

use App\Models\PermohonanSurat;
use Illuminate\Support\Collection;
use Modules\ApiSatima\Contracts\JembatanSurat;
use Modules\ApiSatima\Models\ApiStaf;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Http\Controllers\Api\StafController;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Services\Notifikasi\DaftarWa;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Alur kepala dusun + e-Surat untuk Modules/ApiSatima. Hanya dipakai bila modul API terpasang.
 */
class JembatanApi implements JembatanSurat
{
    public function aktif(): bool
    {
        return TitikSuratModul::bolehAktif();
    }

    public function peran(ApiStaf $user): array
    {
        // Peran persuratan hanya ada di alur kadus + e-Surat; di alur standar surat diproses lewat web.
        if (! AlurDesa::pakaiKadus()) {
            return [];
        }

        $menu = ['kadus' => ModulSeeder::SLUG_KADUS, 'admin' => ModulSeeder::SLUG_DAFTAR, 'arsip' => ModulSeeder::SLUG_ARSIP];

        return array_keys(array_filter($menu, static fn (string $slug): bool => can('b', $slug, user: $user)));
    }

    public function ringkasanBeranda(ApiStaf $user): ?array
    {
        return (new StafController())->ringkasanBeranda($user) ?: null;
    }

    public function idFormat(): array
    {
        return $this->aktif() ? SuratTteFormat::aktif()->pluck('format_surat_id')->map(static fn ($id): int => (int) $id)->all() : [];
    }

    public function kodeTanpaWarga(): array
    {
        return IsianFormat::KODE_TANPA_WARGA;
    }

    public function keadaan(Collection $permohonan): array
    {
        if ($permohonan->isEmpty() || ! $this->aktif()) {
            return [];
        }

        $alasan = $permohonan->mapWithKeys(static fn (PermohonanSurat $p): array => [(int) $p->id => $p->alasan]);

        return SuratTte::where('jalur', SuratTte::ONLINE)->whereIn('permohonan_id', $alasan->keys())->get()
            ->mapWithKeys(static fn (SuratTte $surat): array => [(int) $surat->permohonan_id => [
                'surat_tte_id'    => $surat->id,
                'tahap'           => $surat->tahap->value,
                'posisi'          => $surat->tahap->posisiWarga($surat->dusun, $alasan[(int) $surat->permohonan_id]),
                'dusun'           => $surat->dusun,
                'nomor'           => $surat->nomor,
                'tanggal_tte'     => $surat->tanggal_tte,
                'bisa_dibatalkan' => in_array($surat->tahap, [Tahap::MENUNGGU_KADUS, Tahap::DITOLAK_KADUS, Tahap::ANTREAN_ADMIN], true),
                'bisa_diunduh'    => $surat->tahap->berTte(),
            ]])->all();
    }

    public function riwayat(int $permohonanId): array
    {
        $surat = SuratTte::where('jalur', SuratTte::ONLINE)->where('permohonan_id', $permohonanId)->first();

        return $surat ? $surat->jejak()->get()->map(static fn ($log): array => [
            'aksi'  => $log->aksi,
            'ke'    => $log->ke,
            'waktu' => $log->created_at,
        ])->all() : [];
    }

    public function daftarWa(): mixed
    {
        return DaftarWa::aktif() && PesanSatima::waBelumSiap() === null ? DaftarWa::tautanDaftar() : null;
    }
}
