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
 * Keputusan kepala dusun per putaran (satu putaran baru setiap pengajuan ulang setelah ditolak).
 * Hanya jalur online; surat offline tidak membuat baris di sini.
 */
class SuratKadus extends BaseModel
{
    use ConfigId;

    public const MENUNGGU = 'menunggu';
    public const SETUJU   = 'setuju';
    public const TOLAK    = 'tolak';

    protected $table = 'satima_surat_kadus';

    protected $fillable = [
        'surat_tte_id',
        'putaran',
        'wilayah_id',
        'dusun',
        'status',
        'nomor_pengantar',
        'tanggal_pengantar',
        'alasan',
        'diputus_oleh',
        'atas_nama_kadus',
        'diputus_pada',
    ];

    protected $casts = [
        'putaran'           => 'integer',
        'atas_nama_kadus'   => 'boolean',
        'tanggal_pengantar' => 'date',
        'diputus_pada'      => 'datetime',
    ];

    public function suratTte(): BelongsTo
    {
        return $this->belongsTo(SuratTte::class, 'surat_tte_id');
    }
}
