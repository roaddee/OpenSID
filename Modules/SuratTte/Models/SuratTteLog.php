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


namespace Modules\SuratTte\Models;

use App\Models\BaseModel;
use App\Traits\ConfigId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Jejak audit: satu baris per transisi tahap atau aksi tercatat (koreksi nomor, unduh warga, dst.).
 */
class SuratTteLog extends BaseModel
{
    use ConfigId;

    public const UPDATED_AT = null;

    protected $table = 'satima_surat_tte_log';

    protected $fillable = [
        'surat_tte_id',
        'dari',
        'ke',
        'aksi',
        'oleh_user_id',
        'oleh_penduduk_id',
        'catatan',
        'ip',
    ];

    public function suratTte(): BelongsTo
    {
        return $this->belongsTo(SuratTte::class, 'surat_tte_id');
    }
}
