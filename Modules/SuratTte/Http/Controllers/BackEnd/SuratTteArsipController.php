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
use App\Models\LogSurat;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Services\AksesKadus;
use Modules\SuratTte\Traits\HanyaAlurKadus;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Arsip surat ber-TTE. Admin melihat semua; kepala dusun melihat surat yang dusun penentunya (mis. lokasi usaha)
 * atau dusun domisili subjek/pemohonnya termasuk dusun aksesnya. Bisa dicari berdasarkan nomor pengantar.
 */
class SuratTteArsipController extends Admin_Controller
{
    use HanyaAlurKadus;

    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_ARSIP;
    public $kategori_pengaturan = SettingSeeder::KATEGORI;
    public $aliasController     = 'surat_tte_arsip';

    private AksesKadus $akses;

    public function __construct()
    {
        parent::__construct();
        isCan('b');
        $this->hanyaAlurKadus();
        $this->akses = new AksesKadus();
    }

    public function index()
    {
        $dusun = $this->akses->dusunPengguna(auth('admin')->user());
        $tahun = SuratTte::whereNotNull('tanggal_tte')->selectRaw('distinct year(tanggal_tte) as tahun')->orderByDesc('tahun')->pluck('tahun');

        return view('surattte::backend.arsip.index', [
            'dusun'       => $dusun,
            'daftarDusun' => SuratTte::whereNotNull('dusun')->distinct()->orderBy('dusun')->pluck('dusun'),
            'daftarTahun' => $tahun,
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $pengantar = trim((string) $this->input->post_get('nomor_pengantar'));
        $dusun     = (string) $this->input->post_get('dusun');
        $tahun     = (int) $this->input->post_get('tahun');

        $query = SuratTte::query()
            ->select([
                'satima_surat_tte.*',
                'p.nama as nama_penduduk',
                'p.nik as nik_penduduk',
                'pm.nama as nama_pemohon',
                'f.nama as nama_surat',
                'w.dusun as dusun_domisili',
            ])
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'satima_surat_tte.id_pend')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->leftJoin('tweb_penduduk as pm', static fn ($join) => $join->on('pm.id', '=', 'satima_surat_tte.id_pend_pemohon')
                ->whereColumn('satima_surat_tte.id_pend_pemohon', '!=', 'satima_surat_tte.id_pend'))
            ->leftJoin('tweb_surat_format as f', 'f.id', '=', 'satima_surat_tte.format_surat_id')
            ->tahap(Tahap::BER_TTE, Tahap::DIAMBIL)
            ->when($pengantar !== '', static fn ($query) => $query->where('satima_surat_tte.nomor_pengantar', 'like', '%' . $pengantar . '%'))
            ->when($dusun !== '', static fn ($query) => $query->where(static fn ($q) => $q->where('satima_surat_tte.dusun', $dusun)->orWhere('w.dusun', $dusun)))
            ->when($tahun > 0, static fn ($query) => $query->whereYear('satima_surat_tte.tanggal_tte', $tahun));

        $this->akses->saringArsip($query, auth('admin')->user());

        return datatables()->of($query)
            ->addIndexColumn()
            ->addColumn('aksi', static fn ($row): string => '<a href="' . e(ci_route('surat_tte_arsip.unduh', $row->id)) . '" class="btn bg-fuchsia btn-sm" title="Unduh / cetak PDF ber-TTE" target="_blank"><i class="fa fa-file-pdf-o"></i></a>')
            ->editColumn('nomor', static fn ($row): string => e($row->nomor ?? '-'))
            ->editColumn('tanggal_tte', static fn ($row): string => $row->tanggal_tte ? tgl_indo($row->tanggal_tte->format('Y-m-d')) : '-')
            ->editColumn('nama_penduduk', static fn ($row): string => e($row->nama_penduduk ?? '-') . '<br><small>' . e($row->nik_penduduk ?? '') . '</small>'
                . ($row->nama_pemohon ? '<br><small>dimohon oleh ' . e($row->nama_pemohon) . '</small>' : ''))
            ->editColumn('dusun', static fn ($row): string => e($row->dusun ?? '-') . ($row->dusun_domisili && $row->dusun_domisili !== $row->dusun ? '<br><small>domisili: ' . e($row->dusun_domisili) . '</small>' : ''))
            ->editColumn('nomor_pengantar', static fn ($row): string => $row->nomor_pengantar ? e($row->nomor_pengantar) . '<br><small>' . e($row->tanggal_pengantar ? tgl_indo($row->tanggal_pengantar->format('Y-m-d')) : '') . '</small>' : '-')
            ->editColumn('tahap', static fn ($row): string => '<span class="label label-success">' . e($row->tahap->label()) . '</span>')
            ->filterColumn('nama_penduduk', static fn ($query, $keyword) => $query->where(static fn ($q) => $q->where('p.nama', 'like', "%{$keyword}%")->orWhere('p.nik', 'like', "%{$keyword}%")))
            ->filterColumn('nama_surat', static fn ($query, $keyword) => $query->where('f.nama', 'like', "%{$keyword}%"))
            ->orderColumn('nama_penduduk', 'p.nama $1')
            ->orderColumn('nama_surat', 'f.nama $1')
            ->rawColumns(['aksi', 'nama_penduduk', 'dusun', 'nomor_pengantar', 'tahap'])
            ->make();
    }

    /**
     * Unduh PDF ber-TTE lewat controller berotorisasi (folder desa/arsip tidak bisa diakses langsung).
     */
    public function unduh($id = '')
    {
        $surat = SuratTte::find((int) $id);

        if (! $surat instanceof SuratTte || ! $surat->tahap->berTte() || ! $this->akses->bolehLihatArsip(auth('admin')->user(), $surat)) {
            show_404();
        }

        $nama   = $surat->berkas_tte ?: LogSurat::whereNull('deleted_at')->where('id', $surat->log_surat_id)->value('nama_surat');
        $berkas = $nama ? FCPATH . LOKASI_ARSIP . basename((string) $nama) : null;

        if (! $berkas || ! is_file($berkas)) {
            redirect_with('error', 'Berkas PDF ber-TTE surat ini tidak ditemukan.', ci_route('surat_tte_arsip'));
        }

        return ambilBerkas(basename($berkas), $this->controller, null, LOKASI_ARSIP, true);
    }
}
