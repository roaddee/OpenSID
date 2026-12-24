<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul API Satima: menu Absen Aplikasi — bukti absen perangkat desa lewat aplikasi Android (lokasi GPS, jarak ke
 * kantor, selfie, hasil cek keaktifan wajah).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

use Illuminate\Support\Facades\DB;
use Modules\ApiSatima\Database\Seeders\ModulSeeder;
use Modules\ApiSatima\Database\Seeders\SettingSeeder;
use Modules\ApiSatima\Models\KehadiranLokasi;

defined('BASEPATH') || exit('No direct script access allowed');

class AbsenAplikasiController extends Admin_Controller
{
    public $modul_ini           = ModulSeeder::SLUG_INDUK_ABSEN;
    public $sub_modul_ini       = ModulSeeder::SLUG_ABSEN;
    public $kategori_pengaturan = 'Kehadiran';
    public $aliasController     = 'surat_tte_absen';

    public function __construct()
    {
        parent::__construct();
        isCan('b');
    }

    public function index()
    {
        return view('apisatima::backend.absen.index', [
            'wajibSelfie' => (string) setting(SettingSeeder::WAJIB_SELFIE) === '1',
            'radius'      => (int) (setting('jarak_kehadiran') ?: 50),
            'tanggal'     => date('Y-m-d'),
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $tanggal = (string) $this->input->post('tanggal');
        $query   = DB::table('satima_kehadiran_lokasi as l')
            ->leftJoin('kehadiran_perangkat_desa as k', 'k.id', '=', 'l.kehadiran_id')
            ->leftJoin('tweb_desa_pamong as p', 'p.pamong_id', '=', 'l.pamong_id')
            ->leftJoin('tweb_penduduk as d', 'd.id', '=', 'p.id_pend')
            ->leftJoin('ref_jabatan as j', 'j.id', '=', 'p.jabatan_id')
            ->where('l.config_id', identitas('id'))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal), static fn ($q) => $q->whereDate('l.created_at', $tanggal))
            ->select([
                'l.id', 'l.jenis', 'l.lat', 'l.lng', 'l.akurasi', 'l.jarak', 'l.foto', 'l.keaktifan_lolos', 'l.keaktifan_langkah', 'l.created_at',
                'k.status_kehadiran',
                DB::raw("coalesce(nullif(p.pamong_nama, ''), d.nama) as nama"),
                'j.nama as jabatan',
            ]);

        return datatables()->of($query)
            ->addIndexColumn()
            ->editColumn('created_at', static fn ($r): string => tgl_indo2($r->created_at))
            ->editColumn('nama', static fn ($r): string => e($r->nama ?? '-') . '<br><small>' . e($r->jabatan ?? '') . '</small>')
            ->editColumn('jenis', static fn ($r): string => $r->jenis === 'masuk' ? '<span class="label label-success">Masuk</span>' : '<span class="label label-warning">Keluar</span>' . ($r->status_kehadiran ? '<br><small>' . e($r->status_kehadiran) . '</small>' : ''))
            ->addColumn('lokasi', static fn ($r): string => '<a href="https://www.google.com/maps?q=' . e($r->lat) . ',' . e($r->lng) . '" target="_blank" rel="noopener">' . number_format((float) $r->jarak, 0, ',', '.') . ' m</a>' . ($r->akurasi !== null ? '<br><small>akurasi &plusmn;' . number_format((float) $r->akurasi, 0, ',', '.') . ' m</small>' : ''))
            ->addColumn('keaktifan', static fn ($r): string => match (true) {
                $r->keaktifan_lolos === null => '<span class="text-muted">-</span>',
                (int) $r->keaktifan_lolos === 1 => '<span class="label label-success">Lolos</span>' . ($r->keaktifan_langkah ? '<br><small>' . e($r->keaktifan_langkah) . '</small>' : ''),
                default => '<span class="label label-danger">Tidak lolos</span>',
            })
            ->editColumn('foto', static fn ($r): string => $r->foto
                ? '<a href="' . e(ci_route('surat_tte_absen.foto', $r->id)) . '" target="_blank"><img src="' . e(ci_route('surat_tte_absen.foto', $r->id)) . '" style="height:64px;border-radius:4px" alt="selfie"></a>'
                : '<span class="text-muted">tanpa foto</span>')
            ->filterColumn('nama', static fn ($q, $kata) => $q->where(static fn ($w) => $w->where('p.pamong_nama', 'like', "%{$kata}%")->orWhere('d.nama', 'like', "%{$kata}%")))
            ->rawColumns(['nama', 'jenis', 'lokasi', 'keaktifan', 'foto'])
            ->make();
    }

    public function foto($id = ''): void
    {
        $foto = DB::table('satima_kehadiran_lokasi')->where('config_id', identitas('id'))->where('id', (int) $id)->value('foto');
        $path = $foto ? KehadiranLokasi::folderFoto() . basename((string) $foto) : null;
        if (! $path || ! is_file($path)) {
            show_404();

            return;
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png'   => 'image/png',
            'webp'  => 'image/webp',
            default => 'image/jpeg',
        };
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        readfile($path);

        exit;
    }
}
