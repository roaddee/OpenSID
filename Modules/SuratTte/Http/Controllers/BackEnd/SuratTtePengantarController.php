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


use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Models\SuratKadus;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Services\AksesKadus;
use Modules\SuratTte\Traits\HanyaAlurKadus;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Register surat pengantar kepala dusun: semua surat jalur e-Surat yang membawa nomor pengantar,
 * online (diisi kadus saat setuju) maupun offline (diketik admin dari pengantar kertas, mulai M3).
 * Kadus hanya melihat dusunnya.
 */
class SuratTtePengantarController extends Admin_Controller
{
    use HanyaAlurKadus;

    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_PENGANTAR;
    public $kategori_pengaturan = SettingSeeder::KATEGORI;
    public $aliasController     = 'surat_tte_pengantar';

    public function __construct()
    {
        parent::__construct();
        isCan('b');
        $this->hanyaAlurKadus();
    }

    public function index()
    {
        $akses = new AksesKadus();
        $dusun = $akses->dusunPengguna(auth('admin')->user());

        $tahun = SuratTte::whereNotNull('tanggal_pengantar')->selectRaw('distinct year(tanggal_pengantar) as tahun')->orderByDesc('tahun')->pluck('tahun');

        return view('surattte::backend.pengantar.index', [
            'dusun'       => $dusun,
            'daftarDusun' => $dusun ?? SuratTte::whereNotNull('dusun')->distinct()->orderBy('dusun')->pluck('dusun'),
            'daftarTahun' => $tahun->isEmpty() ? collect([date('Y')]) : $tahun,
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $dusunFilter = (string) $this->input->post_get('dusun');
        $tahun       = (int) $this->input->post_get('tahun');

        $query = SuratTte::query()
            ->select([
                'satima_surat_tte.*',
                'p.nama as nama_pemohon',
                'p.nik as nik_pemohon',
                'f.nama as nama_surat',
            ])
            ->selectSub(static function ($sub): void {
                $sub->from('satima_surat_tte as g')
                    ->selectRaw('count(*)')
                    ->whereColumn('g.config_id', 'satima_surat_tte.config_id')
                    ->whereColumn('g.dusun', 'satima_surat_tte.dusun')
                    ->whereColumn('g.nomor_pengantar', 'satima_surat_tte.nomor_pengantar')
                    ->whereRaw('year(g.tanggal_pengantar) = year(satima_surat_tte.tanggal_pengantar)');
            }, 'jumlah_sama')
            ->selectSub(static function ($sub): void {
                $sub->from('satima_surat_kadus as k')
                    ->select('k.atas_nama_kadus')
                    ->whereColumn('k.surat_tte_id', 'satima_surat_tte.id')
                    ->where('k.status', SuratKadus::SETUJU)
                    ->orderByDesc('k.putaran')
                    ->limit(1);
            }, 'atas_nama_kadus')
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'satima_surat_tte.id_pend')
            ->leftJoin('tweb_surat_format as f', 'f.id', '=', 'satima_surat_tte.format_surat_id')
            ->whereNotNull('satima_surat_tte.nomor_pengantar')
            ->when($dusunFilter !== '', static fn ($query) => $query->where('satima_surat_tte.dusun', $dusunFilter))
            ->when($tahun > 0, static fn ($query) => $query->whereYear('satima_surat_tte.tanggal_pengantar', $tahun));

        (new AksesKadus())->saring($query, auth('admin')->user());

        return datatables()->of($query)
            ->addIndexColumn()
            ->editColumn('tanggal_pengantar', static fn ($row): string => $row->tanggal_pengantar ? tgl_indo($row->tanggal_pengantar->format('Y-m-d')) : '-')
            ->editColumn('nomor_pengantar', static fn ($row): string => e($row->nomor_pengantar) . ((int) $row->jumlah_sama > 1 ? ' <span class="label label-danger" title="Nomor pengantar sama dipakai surat lain di dusun dan tahun yang sama">ganda</span>' : ''))
            ->editColumn('jalur', static fn ($row): string => $row->jalur === SuratTte::ONLINE ? 'Online' : 'Datang ke kantor')
            ->editColumn('pengantar_diisi', static fn ($row): string => match (true) {
                $row->pengantar_diisi !== SuratTte::PENGANTAR_KADUS => 'Admin',
                (bool) $row->atas_nama_kadus                       => 'Admin atas nama kadus',
                default                                            => 'Kadus',
            })
            ->editColumn('tahap', static fn ($row): string => e($row->tahap->label()))
            ->filterColumn('nama_pemohon', static fn ($query, $keyword) => $query->where('p.nama', 'like', "%{$keyword}%"))
            ->filterColumn('nama_surat', static fn ($query, $keyword) => $query->where('f.nama', 'like', "%{$keyword}%"))
            ->orderColumn('nama_pemohon', 'p.nama $1')
            ->orderColumn('nama_surat', 'f.nama $1')
            ->rawColumns(['nomor_pengantar'])
            ->make();
    }
}
