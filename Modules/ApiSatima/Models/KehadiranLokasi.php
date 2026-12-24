<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Lokasi GPS absen kehadiran perangkat desa lewat aplikasi Android (Tahap 4).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Models;

use App\Models\BaseModel;
use App\Traits\ConfigId;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Satu baris per absen masuk/keluar lewat aplikasi: koordinat, akurasi, dan jarak ke kantor desa saat itu.
 * Baris kehadiran inti (kehadiran_perangkat_desa) tetap menjadi sumber rekap.
 */
class KehadiranLokasi extends BaseModel
{
    use ConfigId;

    public const UPDATED_AT = null;

    protected $table = 'satima_kehadiran_lokasi';

    protected $fillable = ['kehadiran_id', 'pamong_id', 'user_id', 'jenis', 'lat', 'lng', 'akurasi', 'jarak', 'foto', 'keaktifan_lolos', 'keaktifan_langkah', 'keaktifan_durasi_ms', 'token_id'];

    /**
     * Folder foto selfie (di luar folder publik; disajikan lewat API/admin yang berhak).
     */
    public static function folderFoto(): string
    {
        return storage_path('app/satima/selfie/');
    }
}
