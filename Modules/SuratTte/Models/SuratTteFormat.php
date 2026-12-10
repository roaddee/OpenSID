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
use App\Traits\ConfigId;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Setelan per format surat: format mana yang lewat e-Surat kabupaten.
 *
 * @property int         $id
 * @property int|null    $config_id
 * @property int         $format_surat_id
 * @property bool        $aktif
 * @property bool        $pakai_kadus
 * @property string|null $isian_dusun       kode isian form penentu dusun (mis. "[form_dusun_lokasi_usaha]"); null = domisili pemohon
 * @property string|null $placeholder_nomor teks pengganti nomor pada pratinjau draf; null = setelan modul
 */
class SuratTteFormat extends BaseModel
{
    use ConfigId;

    protected $table = 'satima_surat_tte_format';

    protected $fillable = [
        'format_surat_id',
        'aktif',
        'pakai_kadus',
        'isian_dusun',
        'placeholder_nomor',
    ];

    protected $casts = [
        'format_surat_id' => 'integer',
        'aktif'           => 'boolean',
        'pakai_kadus'     => 'boolean',
    ];

    public function formatSurat(): BelongsTo
    {
        return $this->belongsTo(FormatSurat::class, 'format_surat_id');
    }

    public function scopeAktif($query)
    {
        return $query->where('aktif', 1);
    }

    /**
     * Placeholder nomor yang berlaku untuk format ini.
     */
    public function placeholder(): string
    {
        return $this->placeholder_nomor ?: (string) (setting('satima_surat_tte_placeholder') ?: '........');
    }
}
