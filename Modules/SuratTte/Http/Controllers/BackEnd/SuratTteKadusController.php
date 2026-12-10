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


use App\Models\PermohonanSurat;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Services\AlurSurat;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Antrean kepala dusun: permohonan warga jalur e-Surat yang menunggu persetujuan kadus dusunnya.
 *
 * Kadus hanya melihat dan memutus dusun di akses_wilayah akunnya (juga lewat URL langsung).
 * Admin/operator yang wilayahnya tidak dibatasi melihat semua dusun dan hanya boleh memutus atas nama
 * kadus bila dusun itu belum punya akun kepala dusun.
 */
class SuratTteKadusController extends Admin_Controller
{
    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_KADUS;
    public $kategori_pengaturan = SettingSeeder::KATEGORI;
    public $aliasController     = 'surat_tte_kadus';

    private AlurSurat $alur;

    public function __construct()
    {
        parent::__construct();
        isCan('b');
        $this->alur = new AlurSurat();
    }

    public function index()
    {
        $user  = auth('admin')->user();
        $dusun = $this->alur->akses()->dusunPengguna($user);

        // Peringatan untuk admin: permohonan yang menunggu di dusun tanpa akun kepala dusun.
        $tanpaKadus = [];
        if ($dusun === null) {
            $menunggu = SuratTte::tahap(Tahap::MENUNGGU_KADUS)->selectRaw('dusun, count(*) as jumlah')->groupBy('dusun')->pluck('jumlah', 'dusun');
            foreach ($menunggu as $namaDusun => $jumlah) {
                if ($this->alur->akses()->kadusUntukDusun($namaDusun ?: null)->isEmpty()) {
                    $tanpaKadus[$namaDusun ?: '(dusun tidak diketahui)'] = $jumlah;
                }
            }
        }

        return view('surattte::backend.kadus.index', [
            'aktif'       => (bool) setting('satima_surat_tte_aktif'),
            'dusun'       => $dusun,
            'tanpaKadus'  => $tanpaKadus,
            'daftarTahap' => Tahap::all(),
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $tahap = (string) $this->input->post_get('tahap');
        $tahap = Tahap::tryFrom($tahap);

        $query = SuratTte::query()
            ->select([
                'satima_surat_tte.*',
                'p.nama as nama_pemohon',
                'p.nik as nik_pemohon',
                'f.nama as nama_surat',
            ])
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'satima_surat_tte.id_pend')
            ->leftJoin('tweb_surat_format as f', 'f.id', '=', 'satima_surat_tte.format_surat_id')
            ->where('satima_surat_tte.jalur', SuratTte::ONLINE)
            ->when($tahap, static fn ($query) => $query->where('satima_surat_tte.tahap', $tahap->value));

        $this->alur->akses()->saring($query, auth('admin')->user());

        return datatables()->of($query)
            ->addIndexColumn()
            ->addColumn('aksi', static fn ($row): string => '<a href="' . e(ci_route('surat_tte_kadus.detail', $row->id)) . '" class="btn bg-purple btn-sm" title="Periksa"><i class="fa fa-eye"></i></a>')
            ->editColumn('created_at', static fn ($row): string => tgl_indo2($row->created_at))
            ->editColumn('tahap', static fn ($row): string => '<span class="label ' . ($row->tahap === Tahap::MENUNGGU_KADUS ? 'label-warning' : ($row->tahap === Tahap::DITOLAK_KADUS ? 'label-danger' : 'label-success')) . '">' . e($row->tahap->label()) . '</span>')
            ->filterColumn('nama_pemohon', static fn ($query, $keyword) => $query->where('p.nama', 'like', "%{$keyword}%"))
            ->filterColumn('nik_pemohon', static fn ($query, $keyword) => $query->where('p.nik', 'like', "%{$keyword}%"))
            ->filterColumn('nama_surat', static fn ($query, $keyword) => $query->where('f.nama', 'like', "%{$keyword}%"))
            ->orderColumn('nama_pemohon', 'p.nama $1')
            ->orderColumn('nama_surat', 'f.nama $1')
            ->rawColumns(['aksi', 'tahap'])
            ->make();
    }

    public function detail($id = '')
    {
        $surat = $this->suratBolehDilihat($id);
        $user  = auth('admin')->user();

        $pemohon = DB::table('tweb_penduduk as p')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->where('p.id', $surat->id_pend)
            ->first(['p.nama', 'p.nik', 'p.alamat_sekarang', 'w.dusun', 'w.rw', 'w.rt']);

        $permohonan = PermohonanSurat::withoutGlobalScopes()->without(['penduduk', 'surat'])->find($surat->permohonan_id);
        $format     = DB::table('tweb_surat_format')->where('id', $surat->format_surat_id)->first(['nama', 'kode_isian']);

        [$bolehPutus, $atasNama, $alasanTidakBoleh] = $this->alur->akses()->bolehPutus($user, $surat);

        return view('surattte::backend.kadus.detail', [
            'surat'           => $surat,
            'pemohon'         => $pemohon,
            'permohonan'      => $permohonan,
            'namaSurat'       => $format->nama ?? '-',
            'isian'           => $this->isianTerbaca($format->kode_isian ?? null, (array) ($permohonan->isian_form ?? [])),
            'syarat'          => $this->syarat($permohonan),
            'putaran'         => $surat->putaranKadus()->get(),
            'jejak'           => $surat->jejak()->get(),
            'namaPengguna'    => DB::table('user')->pluck('nama', 'id'),
            'menunggu'        => $surat->tahap === Tahap::MENUNGGU_KADUS,
            'bolehPutus'      => $bolehPutus && can('u'),
            'atasNama'        => $atasNama,
            'alasanTidakBoleh' => $alasanTidakBoleh,
            'kadus'           => $this->alur->akses()->kadusUntukDusun($surat->dusun),
            'hariIni'         => date('d-m-Y'),
        ]);
    }

    public function setujui($id = ''): void
    {
        isCan('u');
        $surat = $this->suratBolehDilihat($id);

        try {
            $peringatan = $this->alur->setujui(
                $surat,
                auth('admin')->user(),
                (string) $this->input->post('nomor_pengantar'),
                (string) $this->input->post('tanggal_pengantar'),
            );
        } catch (AlurSuratException $e) {
            redirect_with('error', $e->getMessage(), ci_route('surat_tte_kadus.detail', $surat->id));
        }

        if ($peringatan) {
            redirect_with('warning', 'Permohonan disetujui dan diteruskan ke admin. ' . $peringatan, ci_route('surat_tte_kadus'));
        }

        redirect_with('success', 'Permohonan disetujui dan diteruskan ke admin desa.', ci_route('surat_tte_kadus'));
    }

    public function tolak($id = ''): void
    {
        isCan('u');
        $surat = $this->suratBolehDilihat($id);

        try {
            $this->alur->tolak($surat, auth('admin')->user(), (string) $this->input->post('alasan'));
        } catch (AlurSuratException $e) {
            redirect_with('error', $e->getMessage(), ci_route('surat_tte_kadus.detail', $surat->id));
        }

        redirect_with('success', 'Permohonan ditolak. Warga mendapat pesan berisi alasan penolakan.', ci_route('surat_tte_kadus'));
    }

    /**
     * Surat jalur online yang boleh dilihat pengguna ini; dusun lain dianggap tidak ada.
     */
    private function suratBolehDilihat($id): SuratTte
    {
        $surat = SuratTte::where('jalur', SuratTte::ONLINE)->find((int) $id);

        if (! $surat instanceof SuratTte || ! $this->alur->akses()->bolehLihat(auth('admin')->user(), $surat)) {
            show_404();
        }

        return $surat;
    }

    /**
     * Isian form permohonan dengan label dari kode isian format surat.
     *
     * @return array<string, string> label => nilai
     */
    private function isianTerbaca(?string $kodeIsian, array $isianForm): array
    {
        $hasil = [];

        foreach ((array) json_decode((string) $kodeIsian) as $item) {
            if (empty($item->nama)) {
                continue;
            }

            $kunci = underscore($item->nama, true, true);
            if (array_key_exists($kunci, $isianForm) && is_scalar($isianForm[$kunci])) {
                $hasil[$item->nama] = (string) $isianForm[$kunci];
            }
        }

        return $hasil;
    }

    /**
     * @return list<array{nama: string, dokumen: string}>
     */
    private function syarat(?PermohonanSurat $permohonan): array
    {
        $hasil = [];

        foreach ((array) ($permohonan->syarat ?? []) as $refSyaratId => $dokumenId) {
            $hasil[] = [
                'nama'    => (string) DB::table('ref_syarat_surat')->where('ref_syarat_id', $refSyaratId)->value('ref_syarat_nama'),
                'dokumen' => $dokumenId == '-1' ? 'Bawa bukti fisik ke Kantor Desa' : (string) DB::table('dokumen')->where('id', $dokumenId)->value('nama'),
            ];
        }

        return $hasil;
    }
}
