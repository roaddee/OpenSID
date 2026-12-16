<?php

/*
 *
 * File ini bagian dari:
 *
 * OpenSID
 *
 * Sistem informasi desa sumber terbuka untuk memajukan desa
 *
 * Aplikasi dan source code ini dirilis berdasarkan lisensi GPL V3
 *
 * Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * Hak Cipta 2016 - 2026 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 *
 * Dengan ini diberikan izin, secara gratis, kepada siapa pun yang mendapatkan salinan
 * dari perangkat lunak ini dan file dokumentasi terkait ("Aplikasi Ini"), untuk diperlakukan
 * tanpa batasan, termasuk hak untuk menggunakan, menyalin, mengubah dan/atau mendistribusikan,
 * asal tunduk pada syarat berikut:
 *
 * Pemberitahuan hak cipta di atas dan pemberitahuan izin ini harus disertakan dalam
 * setiap salinan atau bagian penting Aplikasi Ini. Barang siapa yang menghapus atau menghilangkan
 * pemberitahuan ini melanggar ketentuan lisensi Aplikasi Ini.
 *
 * PERANGKAT LUNAK INI DISEDIAKAN "SEBAGAIMANA ADANYA", TANPA JAMINAN APA PUN, BAIK TERSURAT MAUPUN
 * TERSIRAT. PENULIS ATAU PEMEGANG HAK CIPTA SAMA SEKALI TIDAK BERTANGGUNG JAWAB ATAS KLAIM, KERUSAKAN ATAU
 * KEWAJIBAN APAPUN ATAS PENGGUNAAN ATAU LAINNYA TERKAIT APLIKASI INI.
 *
 * @package   OpenSID
 * @author    Tim Pengembang OpenDesa
 * @copyright Hak Cipta 2009 - 2015 Combine Resource Institution (http://lumbungkomunitas.net/)
 * @copyright Hak Cipta 2016 - 2026 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 *
 */

namespace App\Models;

use App\Traits\ConfigId;
use Illuminate\Support\Facades\DB;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * @property int $id
 * @property int $config_id
 * @property int|null $nomor_urut
 * @property string $tanggal_penerimaan
 * @property string|null $nomor_surat
 * @property string|null $kode_surat
 * @property string $tanggal_surat
 * @property string|null $pengirim
 * @property string|null $isi_singkat
 * @property string|null $isi_disposisi
 * @property string|null $berkas_scan
 * @property string|null $lokasi_arsip
 * @property string|null $nomor_item_arsip
 * @property string|null $uraian_informasi_arsip
 * @property string|null $tingkat_perkembangan
 * @property string|null $jumlah_lembar
 * @property string|null $kategori_arsip
 * @property string|null $keterangan_arsip
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk arsipFisikSuratMasuk()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk autocomplete()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk tahun()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereBerkasScan($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereConfigId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereIsiDisposisi($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereIsiSingkat($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereKodeSurat($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereLokasiArsip($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereNomorSurat($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereNomorUrut($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk wherePengirim($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereTanggalPenerimaan($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk whereTanggalSurat($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SuratMasuk withoutConfigId($configId = '')
 * @mixin \Eloquent
 */
class SuratMasuk extends BaseModel
{
    use ConfigId;

    /**
     * The timestamps for the model.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'surat_masuk';

    /**
     * The fillable with the model.
     *
     * @var array
     */
    protected $fillable = [
        'config_id',
        'nomor_urut',
        'tanggal_penerimaan',
        'nomor_surat',
        'kode_surat',
        'tanggal_surat',
        'tanggal_catat',
        'pengirim',
        'isi_singkat',
        'isi_disposisi',
        'berkas_scan',
        'lokasi_arsip',
        // Satima: isian arsip untuk laporan Daftar Berkas dan Isi Berkas
        'nomor_item_arsip',
        'uraian_informasi_arsip',
        'tingkat_perkembangan',
        'jumlah_lembar',
        'kategori_arsip',
        'keterangan_arsip',
    ];

    /**
     * Satima: pilihan isian arsip.
     */
    public const TINGKAT_PERKEMBANGAN = ['Asli', 'Copy'];

    public const KATEGORI_ARSIP = ['Terbuka', 'Tertutup'];

    public static function boot(): void
    {
        parent::boot();

        static::updating(static function ($model): void {
            static::deleteFile($model, 'berkas_scan');
        });

        static::deleting(static function ($model): void {
            static::deleteFile($model, 'berkas_scan', true);
        });
    }

    public static function deleteFile($model, ?string $file, $deleting = false): void
    {
        if ($model->isDirty($file) || $deleting) {
            $gambar = LOKASI_ARSIP . $model->getOriginal($file);
            if (file_exists($gambar)) {
                unlink($gambar);
            }
        }
    }

    /**
     * Satima: Nomor Item Arsip berikutnya = urutan per kode klasifikasi dalam tahun tanggal surat (0001, 0002, ...).
     * Diambil dari nomor terbesar yang sudah ada, jadi tidak bentrok bila ada surat yang dihapus.
     */
    public static function nomorItemArsipBerikutnya(?string $kode, $tahun, $kecualiId = null): string
    {
        $terbesar = static::query()
            ->where('kode_surat', (string) $kode)
            ->when($tahun, static fn ($q) => $q->whereYear('tanggal_surat', $tahun))
            ->when($kecualiId, static fn ($q) => $q->where('id', '!=', $kecualiId))
            ->pluck('nomor_item_arsip')
            ->map(static fn ($nomor) => ctype_digit((string) $nomor) ? (int) $nomor : 0)
            ->max() ?? 0;

        return str_pad((string) ($terbesar + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Satima: apakah Nomor Item Arsip sudah dipakai surat lain dengan kode klasifikasi dan tahun yang sama.
     */
    public static function nomorItemArsipDipakai(?string $nomor, ?string $kode, $tahun, $kecualiId = null): bool
    {
        if ($nomor === null || $nomor === '') {
            return false;
        }

        return static::query()
            ->where('kode_surat', (string) $kode)
            ->where('nomor_item_arsip', $nomor)
            ->when($tahun, static fn ($q) => $q->whereYear('tanggal_surat', $tahun))
            ->when($kecualiId, static fn ($q) => $q->where('id', '!=', $kecualiId))
            ->exists();
    }

    public function scopeTahun($query)
    {
        return $query->selectRaw('YEAR(tanggal_surat) as tahun')->distinct()->orderBy('tahun', 'desc');
    }

    public function scopeAutocomplete($query)
    {
        $query->select('pengirim')->distinct()->orderBy('pengirim');

        return $query->limit(15)->pluck('pengirim')->toArray();
    }

    /**
     * Scope daftar arsip fisik surat masuk.
     *
     * @var \Illuminate\Database\Eloquent\Builder
     */
    public function scopeArsipFisikSuratMasuk(mixed $query)
    {
        return $query->select('id', 'nomor_surat as nomor_dokumen', 'tanggal_surat as tanggal_dokumen', 'isi_singkat as nama_dokumen', DB::raw('\'2-1\' as jenis'), DB::raw('\'surat_masuk\' as nama_jenis'), 'lokasi_arsip', DB::raw('\'surat_masuk\' as modul_asli'), DB::raw('EXTRACT(YEAR FROM tanggal_surat) as tahun'), DB::raw('\'surat_masuk\' as kategori'), DB::raw('NULL as lampiran'))
            ->whereNotNull('berkas_scan');
    }
}
