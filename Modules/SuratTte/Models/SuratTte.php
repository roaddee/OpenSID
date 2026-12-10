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
use App\Models\FormatSurat;
use App\Models\LogSurat;
use App\Models\PermohonanSurat;
use App\Traits\ConfigId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\SuratTte\Enums\Tahap;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Satu baris per surat di jalur e-Surat kabupaten. Kolom `tahap` adalah sumber kebenaran alur.
 *
 * Rujukan ke tabel inti (permohonan_id, log_surat_id, id_pend, wilayah_id) sengaja tanpa foreign key.
 *
 * @property int         $id
 * @property int|null    $config_id
 * @property string      $jalur              online / offline
 * @property int|null    $permohonan_id
 * @property int|null    $log_surat_id
 * @property int         $format_surat_id
 * @property int|null    $id_pend
 * @property int|null    $id_pend_pemohon
 * @property int|null    $wilayah_id
 * @property string|null $dusun
 * @property string|null $nomor_pengantar
 * @property string|null $tanggal_pengantar
 * @property string|null $pengantar_diisi    kadus / admin
 * @property Tahap       $tahap
 * @property string|null $nomor              nomor surat dari e-Surat kabupaten
 */
class SuratTte extends BaseModel
{
    use ConfigId;

    public const ONLINE  = 'online';
    public const OFFLINE = 'offline';

    public const PENGANTAR_KADUS = 'kadus';
    public const PENGANTAR_ADMIN = 'admin';

    protected $table = 'satima_surat_tte';

    protected $fillable = [
        'jalur',
        'permohonan_id',
        'log_surat_id',
        'format_surat_id',
        'id_pend',
        'id_pend_pemohon',
        'wilayah_id',
        'dusun',
        'nomor_pengantar',
        'tanggal_pengantar',
        'pengantar_diisi',
        'tahap',
        'nomor',
        'tanggal_tte',
        'tautan_verifikasi',
        'berkas_asli',
        'berkas_tte',
        'hash_tte',
        'dikirim_pada',
        'dikirim_oleh',
        'diunggah_pada',
        'diunggah_oleh',
        'diambil_pada',
        'catatan',
    ];

    protected $casts = [
        'tahap'             => Tahap::class,
        'tanggal_pengantar' => 'date',
        'tanggal_tte'       => 'date',
        'dikirim_pada'      => 'datetime',
        'diunggah_pada'     => 'datetime',
        'diambil_pada'      => 'datetime',
    ];

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanSurat::class, 'permohonan_id');
    }

    public function logSurat(): BelongsTo
    {
        return $this->belongsTo(LogSurat::class, 'log_surat_id');
    }

    public function formatSurat(): BelongsTo
    {
        return $this->belongsTo(FormatSurat::class, 'format_surat_id');
    }

    public function putaranKadus(): HasMany
    {
        return $this->hasMany(SuratKadus::class, 'surat_tte_id')->orderBy('putaran');
    }

    public function jejak(): HasMany
    {
        return $this->hasMany(SuratTteLog::class, 'surat_tte_id')->orderBy('created_at');
    }

    public function scopeTahap($query, Tahap ...$tahap)
    {
        return $query->whereIn('tahap', array_map(static fn (Tahap $item): string => $item->value, $tahap));
    }
}
