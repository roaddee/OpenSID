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

use Modules\ApiSatima\Services\PushSatima;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Push ke aplikasi Android lewat Modules/ApiSatima. Tanpa modul itu tidak ada aplikasi, jadi tidak ada yang dikirim dan
 * kabar tetap berjalan lewat WhatsApp/email.
 */
class PushAplikasi
{
    public static function tersedia(): bool
    {
        return class_exists(PushSatima::class);
    }

    public static function aktif(): bool
    {
        return self::tersedia() && PushSatima::aktif();
    }

    /**
     * @param list<int>                  $userId
     * @param array<string, scalar|null> $data
     */
    public static function keStaf(array $userId, string $judul, string $isi, array $data = []): int
    {
        return self::tersedia() ? PushSatima::keStaf($userId, $judul, $isi, $data) : 0;
    }

    /**
     * @param list<int> $userId
     *
     * @return list<int>
     */
    public static function stafBerToken(array $userId): array
    {
        return self::tersedia() ? PushSatima::stafBerToken($userId) : [];
    }

    public static function wargaBerToken(int $idPend): bool
    {
        return self::tersedia() && PushSatima::wargaBerToken($idPend);
    }
}
