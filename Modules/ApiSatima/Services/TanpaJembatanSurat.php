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

namespace Modules\ApiSatima\Services;

use Illuminate\Support\Collection;
use Modules\ApiSatima\Contracts\JembatanSurat;
use Modules\ApiSatima\Models\ApiStaf;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Tanpa modul alur surat tambahan: semua surat mengikuti alur standar OpenSID.
 */
class TanpaJembatanSurat implements JembatanSurat
{
    public function aktif(): bool
    {
        return false;
    }

    public function peran(ApiStaf $user): array
    {
        return [];
    }

    public function ringkasanBeranda(ApiStaf $user): ?array
    {
        return null;
    }

    public function idFormat(): array
    {
        return [];
    }

    public function kodeTanpaWarga(): array
    {
        return [];
    }

    public function keadaan(Collection $permohonan): array
    {
        return [];
    }

    public function riwayat(int $permohonanId): array
    {
        return [];
    }

    public function daftarWa(): mixed
    {
        return null;
    }
}
