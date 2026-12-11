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
use App\Models\PermohonanSurat;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Services\AlurSurat;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Daftar Surat TTE: surat jalur e-Surat kabupaten yang sudah dicetak dengan nomor e-Surat (SIAP_TTE dst.).
 * Admin mengunduh PDF bernomor untuk diunggah ke e-Surat, atau membatalkan cetak bila ada salah isi.
 */
class SuratTteController extends Admin_Controller
{
    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_DAFTAR;
    public $kategori_pengaturan = SettingSeeder::KATEGORI;
    public $aliasController     = 'surat_tte';

    private AlurSurat $alur;

    public function __construct()
    {
        parent::__construct();
        isCan('b');
        $this->alur = new AlurSurat();
    }

    public function index()
    {
        return view('surattte::backend.daftar.index', [
            'aktif'       => (bool) setting('satima_surat_tte_aktif'),
            'daftarTahap' => Tahap::all(),
            'bolehUbah'   => can('u'),
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $tahap = Tahap::tryFrom((string) $this->input->post_get('tahap'));
        $jalur = (string) $this->input->post_get('jalur');
        $ubah  = can('u');

        $query = SuratTte::query()
            ->select([
                'satima_surat_tte.*',
                'p.nama as nama_penduduk',
                'p.nik as nik_penduduk',
                'f.nama as nama_surat',
                'ps.status as status_permohonan',
            ])
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'satima_surat_tte.id_pend')
            ->leftJoin('permohonan_surat as ps', 'ps.id', '=', 'satima_surat_tte.permohonan_id')
            ->leftJoin('tweb_surat_format as f', 'f.id', '=', 'satima_surat_tte.format_surat_id')
            ->whereNotIn('satima_surat_tte.tahap', [Tahap::MENUNGGU_KADUS->value, Tahap::DITOLAK_KADUS->value])
            ->when($tahap, static fn ($query) => $query->where('satima_surat_tte.tahap', $tahap->value))
            ->when(in_array($jalur, [SuratTte::ONLINE, SuratTte::OFFLINE], true), static fn ($query) => $query->where('satima_surat_tte.jalur', $jalur));

        $this->alur->akses()->saring($query, auth('admin')->user());

        return datatables()->of($query)
            ->addIndexColumn()
            ->addColumn('aksi', static function ($row) use ($ubah): string {
                $aksi = '';
                if ($row->log_surat_id) {
                    $aksi .= '<a href="' . e(ci_route('surat_tte.unduh', $row->id)) . '" class="btn bg-navy btn-sm" title="Unduh PDF bernomor"><i class="fa fa-download"></i></a> ';
                }
                if ($row->tahap === Tahap::ANTREAN_ADMIN && $row->permohonan_id) {
                    if ((int) $row->status_permohonan === PermohonanSurat::SEDANG_DIPERIKSA) {
                        $aksi .= '<a href="' . e(ci_route('permohonan_surat_admin.periksa', $row->permohonan_id)) . '" class="btn btn-social bg-purple btn-sm" title="Periksa dan cetak"><i class="fa fa-print"></i> Periksa</a> ';
                    } elseif ($ubah && (int) $row->status_permohonan === PermohonanSurat::MENUNGGU_TANDA_TANGAN) {
                        // Pratinjau bawaan memindahkan permohonan ke "Menunggu Tandatangan" walau belum dicetak.
                        $aksi .= '<a href="' . e(ci_route('surat_tte.buka', $row->id)) . '" class="btn btn-social btn-warning btn-sm" title="Sudah dipratinjau tetapi belum dicetak: buka lagi untuk diperiksa"><i class="fa fa-unlock"></i> Buka periksa</a> ';
                    }
                }
                if ($ubah && in_array($row->tahap, [Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE], true)) {
                    $aksi .= '<a href="#" data-href="' . e(ci_route('surat_tte.batal', $row->id)) . '" data-nomor="' . e($row->nomor) . '" class="btn bg-maroon btn-sm batal-cetak" title="Batal cetak"><i class="fa fa-undo"></i></a>';
                }

                return $aksi;
            })
            ->editColumn('updated_at', static fn ($row): string => tgl_indo2($row->updated_at))
            ->editColumn('nomor', static fn ($row): string => e($row->nomor ?? '-'))
            ->editColumn('jalur', static fn ($row): string => $row->jalur === SuratTte::ONLINE ? 'Online' : 'Datang ke kantor')
            ->editColumn('nomor_pengantar', static fn ($row): string => $row->nomor_pengantar ? e($row->nomor_pengantar) . '<br><small>' . e($row->tanggal_pengantar ? tgl_indo($row->tanggal_pengantar->format('Y-m-d')) : '') . '</small>' : '-')
            ->editColumn('tahap', static fn ($row): string => '<span class="label ' . match ($row->tahap) {
                Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE => 'label-primary',
                Tahap::BER_TTE, Tahap::DIAMBIL       => 'label-success',
                Tahap::DIBATALKAN                    => 'label-default',
                default                              => 'label-warning',
            } . '">' . e($row->tahap->label()) . '</span>')
            ->filterColumn('nama_penduduk', static fn ($query, $keyword) => $query->where('p.nama', 'like', "%{$keyword}%"))
            ->filterColumn('nama_surat', static fn ($query, $keyword) => $query->where('f.nama', 'like', "%{$keyword}%"))
            ->orderColumn('nama_penduduk', 'p.nama $1')
            ->orderColumn('nama_surat', 'f.nama $1')
            ->rawColumns(['aksi', 'tahap', 'nomor_pengantar'])
            ->make();
    }

    /**
     * PDF bernomor (hasil Cetak PDF) untuk diunggah ke e-Surat kabupaten.
     */
    public function unduh($id = '')
    {
        $surat  = $this->suratBolehDilihat($id);
        $log    = $surat->log_surat_id ? LogSurat::whereNull('deleted_at')->find($surat->log_surat_id) : null;
        $berkas = $log ? FCPATH . LOKASI_ARSIP . basename((string) $log->nama_surat) : null;

        if (! $berkas || ! is_file($berkas)) {
            redirect_with('error', 'Berkas PDF surat ini tidak ditemukan. Cetak ulang surat bila perlu.', ci_route('surat_tte'));
        }

        $this->load->helper('download');
        force_download($berkas, null);
    }

    public function batal($id = ''): void
    {
        isCan('u');

        $surat = $this->suratBolehDilihat($id);

        try {
            $this->alur->batalCetak($surat, auth('admin')->user(), (string) $this->input->post('alasan'));
        } catch (AlurSuratException $e) {
            redirect_with('error', $e->getMessage(), ci_route('surat_tte'));
        }

        redirect_with('success', $surat->jalur === SuratTte::ONLINE
            ? 'Cetak dibatalkan. Permohonan kembali ke Permohonan Surat (Sedang Diperiksa) untuk dicetak ulang.'
            : 'Cetak dibatalkan. Buat surat baru dari menu Cetak Surat bila perlu.', ci_route('surat_tte'));
    }

    /**
     * Permohonan online yang sudah dipratinjau (status bawaan Menunggu Tandatangan) tetapi belum dicetak:
     * kembalikan ke Sedang Diperiksa supaya form periksa bisa dibuka lagi (mis. untuk mengisi nomor e-Surat).
     */
    public function buka($id = ''): void
    {
        isCan('u');

        $surat      = $this->suratBolehDilihat($id);
        $permohonan = $surat->permohonan()->first();

        if ($surat->tahap !== Tahap::ANTREAN_ADMIN || ! $permohonan instanceof PermohonanSurat || (int) $permohonan->status !== PermohonanSurat::MENUNGGU_TANDA_TANGAN) {
            redirect_with('error', 'Permohonan ini tidak perlu dibuka kembali.', ci_route('surat_tte'));
        }

        $permohonan->status = PermohonanSurat::SEDANG_DIPERIKSA;
        $permohonan->saveQuietly();
        $this->alur->catat($surat, 'buka_periksa', null, null, 'Permohonan dikembalikan ke Sedang Diperiksa', auth('admin')->id());

        redirect_with('success', 'Permohonan dibuka kembali. Silakan periksa dan cetak.', ci_route('permohonan_surat_admin.periksa', $permohonan->id));
    }

    private function suratBolehDilihat($id): SuratTte
    {
        $surat = SuratTte::find((int) $id);

        if (! $surat instanceof SuratTte || ! $this->alur->akses()->bolehLihat(auth('admin')->user(), $surat)) {
            show_404();
        }

        return $surat;
    }
}
