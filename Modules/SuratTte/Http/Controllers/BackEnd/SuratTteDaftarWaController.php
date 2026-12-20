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

use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Services\AksesKadus;
use Modules\SuratTte\Services\Notifikasi\DaftarWa;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pendaftaran Layanan Mandiri lewat WA: daftar pendaftar, setujui/tolak yang menunggu (nomor WA berbeda dengan telepon
 * data penduduk). Kadus (wilayah dibatasi) hanya melihat dan memutus pendaftar dusunnya.
 */
class SuratTteDaftarWaController extends Admin_Controller
{
    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_DAFTAR_WA;
    public $kategori_pengaturan = SettingSeeder::KATEGORI_NOTIFIKASI;
    public $aliasController     = 'surat_tte_daftar_wa';

    public function __construct()
    {
        parent::__construct();
        isCan('b');
    }

    public function index()
    {
        $user   = auth('admin')->user();
        $dusun  = (new AksesKadus())->dusunPengguna($user);
        $status = (string) $this->input->get('status');

        $query = DaftarWa::query()->orderByRaw("case when status = 'menunggu' then 0 else 1 end")->orderByDesc('id');
        if ($dusun !== null) {
            $query->whereIn('dusun', $dusun->all() ?: ['-']);
        }
        if (isset(DaftarWa::STATUS[$status])) {
            $query->where('status', $status);
        }

        $baris = $query->limit(300)->get();
        $nama  = DB::table('tweb_penduduk')->whereIn('id', $baris->pluck('id_pend')->filter()->all())->pluck('nama', 'id');
        $staf  = DB::table('user')->whereIn('id', $baris->pluck('diputus_oleh')->filter()->all())->pluck('nama', 'id');

        return view('surattte::backend.daftar_wa.index', [
            'baris'      => $baris,
            'nama'       => $nama,
            'staf'       => $staf,
            'status'     => $status,
            'menunggu'   => (clone DaftarWa::query())->where('status', DaftarWa::MENUNGGU)->when($dusun !== null, static fn ($q) => $q->whereIn('dusun', $dusun->all() ?: ['-']))->count(),
            'bolehUbah'  => can('u'),
            'operator'   => $dusun === null && can('u'),
            'aktif'      => DaftarWa::aktif(),
            'waBelumSiap' => PesanSatima::waBelumSiap(),
            'namaGateway' => ($g = PesanSatima::gatewayWa()) ? $g::nama() : '-',
            'webhook'    => DaftarWa::alamatWebhook(),
            'tautanDaftar' => DaftarWa::tautanDaftar(),
        ]);
    }

    public function setujui($id = ''): void
    {
        isCan('u');
        $daftar = $this->pendaftaran((int) $id);
        $hasil  = DaftarWa::setujui($daftar->id, (int) auth('admin')->id());
        redirect_with($hasil['berhasil'] ? 'success' : 'error', $hasil['pesan'], ci_route('surat_tte_daftar_wa'));
    }

    public function tolak($id = ''): void
    {
        isCan('u');
        $daftar = $this->pendaftaran((int) $id);
        $hasil  = DaftarWa::tolak($daftar->id, (int) auth('admin')->id(), trim((string) $this->input->post('alasan')));
        redirect_with($hasil['berhasil'] ? 'success' : 'error', $hasil['pesan'], ci_route('surat_tte_daftar_wa'));
    }

    private function pendaftaran(int $id): object
    {
        $daftar = DaftarWa::query()->where('id', $id)->first();
        $user   = auth('admin')->user();
        if (! $daftar || ! $user || ! DaftarWa::boleh($user, $daftar)) {
            redirect_with('error', 'Pendaftaran tidak ditemukan atau bukan wewenang Anda.', ci_route('surat_tte_daftar_wa'));
            exit;
        }

        return $daftar;
    }
}
