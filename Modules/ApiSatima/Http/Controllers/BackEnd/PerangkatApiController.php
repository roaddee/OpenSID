<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul API Satima: API /api/satima/v1 untuk aplikasi Android (Pintu Desa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */
use Illuminate\Support\Facades\DB;
use Modules\ApiSatima\Database\Seeders\ModulSeeder;
use Modules\ApiSatima\Models\ApiPerangkat;
use Modules\ApiSatima\Models\ApiStaf;
use Modules\ApiSatima\Models\ApiWarga;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Perangkat yang masuk lewat API /api/satima/v1 (aplikasi Android): daftar token dan pencabutan.
 */
class PerangkatApiController extends Admin_Controller
{
    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_API;
    public $aliasController     = 'surat_tte_api';

    public function __construct()
    {
        parent::__construct();
        isCan('b');
    }

    public function index()
    {
        return view('apisatima::backend.api.index', [
            'bolehUbah' => can('u'),
            'alamatApi' => rtrim(base_url(), '/') . '/api/satima/v1',
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $ubah  = can('u');
        $staf  = (new ApiStaf())->getMorphClass();
        $warga = (new ApiWarga())->getMorphClass();
        $query = DB::table('personal_access_tokens as t')
            ->leftJoin('user as u', static fn ($j) => $j->on('u.id', '=', 't.tokenable_id')->where('t.tokenable_type', $staf))
            ->leftJoin('tweb_penduduk_mandiri as m', static fn ($j) => $j->on('m.id', '=', 't.tokenable_id')->where('t.tokenable_type', $warga))
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'm.id_pend')
            ->leftJoin('satima_api_perangkat as d', 'd.token_id', '=', 't.id')
            ->whereIn('t.tokenable_type', [$staf, $warga])
            ->select([
                't.id', 't.name', 't.tokenable_type', 't.last_used_at', 't.expires_at', 't.created_at',
                DB::raw("coalesce(u.nama, p.nama) as pemilik"),
                DB::raw("coalesce(u.username, p.nik) as akun"),
                DB::raw('d.fcm_token is not null as ada_fcm'),
            ]);

        return datatables()->of($query)
            ->addIndexColumn()
            ->addColumn('aksi', static fn ($row): string => $ubah
                ? '<a href="#" data-href="' . e(ci_route('surat_tte_api.cabut', $row->id)) . '" data-nama="' . e($row->name) . '" class="btn bg-maroon btn-sm cabut-token" title="Cabut token"><i class="fa fa-ban"></i></a>'
                : '')
            ->editColumn('tokenable_type', static fn ($row): string => $row->tokenable_type === $warga ? 'Warga' : 'Perangkat desa')
            ->editColumn('pemilik', static fn ($row): string => e($row->pemilik ?? '-') . '<br><small>' . e($row->akun ?? '') . '</small>')
            ->editColumn('name', static fn ($row): string => e($row->name) . ($row->ada_fcm ? ' <i class="fa fa-bell-o" title="Notifikasi push terdaftar"></i>' : ''))
            ->editColumn('last_used_at', static fn ($row): string => $row->last_used_at ? tgl_indo2($row->last_used_at) : '-')
            ->editColumn('expires_at', static fn ($row): string => $row->expires_at ? tgl_indo2($row->expires_at) : '-')
            ->editColumn('created_at', static fn ($row): string => tgl_indo2($row->created_at))
            ->filterColumn('pemilik', static fn ($q, $keyword) => $q->where(static fn ($w) => $w->where('u.nama', 'like', "%{$keyword}%")->orWhere('p.nama', 'like', "%{$keyword}%")->orWhere('u.username', 'like', "%{$keyword}%")->orWhere('p.nik', 'like', "%{$keyword}%")))
            ->rawColumns(['aksi', 'pemilik', 'name'])
            ->make();
    }

    public function cabut($id = ''): void
    {
        isCan('u');

        $id = (int) $id;
        ApiPerangkat::where('token_id', $id)->delete();
        $hapus = DB::table('personal_access_tokens')->where('id', $id)->whereIn('tokenable_type', [(new ApiStaf())->getMorphClass(), (new ApiWarga())->getMorphClass()])->delete();

        redirect_with($hapus ? 'success' : 'error', $hapus ? 'Token dicabut. Perangkat itu harus masuk ulang.' : 'Token tidak ditemukan.', ci_route('surat_tte_api'));
    }
}
