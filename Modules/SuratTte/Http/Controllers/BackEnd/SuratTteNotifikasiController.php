<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul Surat TTE: menu Notifikasi WA & Email — status gateway WhatsApp/SMTP, kanal per perangkat desa (nyala/mati),
 * WA untuk warga Layanan Mandiri, kirim uji, dan riwayat pengiriman.
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Services\AlurDesa;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Modules\SuratTte\Services\PushAplikasi;

defined('BASEPATH') || exit('No direct script access allowed');

class SuratTteNotifikasiController extends Admin_Controller
{
    public $modul_ini           = ModulSeeder::SLUG_INDUK;
    public $sub_modul_ini       = ModulSeeder::SLUG_NOTIFIKASI;
    public $kategori_pengaturan = SettingSeeder::KATEGORI_NOTIFIKASI;
    public $aliasController     = 'surat_tte_notifikasi';

    public function __construct()
    {
        parent::__construct();
        isCan('b');
    }

    public function index()
    {
        $gateway = PesanSatima::gatewayWa();

        return view('surattte::backend.notifikasi.index', [
            'bolehUbah'      => can('u'),
            'waBelumSiap'    => PesanSatima::waBelumSiap(),
            'emailBelumSiap' => PesanSatima::emailBelumSiap(),
            'namaGateway'    => $gateway ? $gateway::nama() : '-',
            'smtp'           => PesanSatima::setelanSmtp()['host'],
            'pushAktif'      => PushAplikasi::aktif(),
            'alurKadus'      => AlurDesa::pakaiKadus(),
            'tanpaAplikasi'  => PesanSatima::hanyaTanpaAplikasi(),
            'waWargaBelumSiap'    => PesanSatima::waWargaBelumSiap(),
            'wargaTanpaAplikasi'  => PesanSatima::wargaHanyaTanpaAplikasi(),
            'wargaBernomor'       => DB::table('tweb_penduduk_mandiri as m')
                ->join('tweb_penduduk as d', 'd.id', '=', 'm.id_pend')
                ->where('d.config_id', identitas('id'))
                ->whereNotNull('d.telepon')->where('d.telepon', '!=', '')
                ->count(),
            'wargaMandiri'        => DB::table('tweb_penduduk_mandiri')->where('config_id', identitas('id'))->count(),
            'penerima'       => PesanSatima::penerima(),
            'riwayat'        => $this->riwayat(),
        ]);
    }

    /**
     * 50 pengiriman terakhir; penerima warga (kolom id_pend) ditampilkan dengan nama penduduk.
     */
    private function riwayat()
    {
        $query = DB::table(PesanSatima::TABEL_LOG . ' as l')
            ->leftJoin('user as u', 'u.id', '=', 'l.user_id')
            ->where('l.config_id', identitas('id'))
            ->orderByDesc('l.id')
            ->limit(50);

        if (Schema::hasColumn(PesanSatima::TABEL_LOG, 'id_pend')) {
            return $query->leftJoin('tweb_penduduk as d', 'd.id', '=', 'l.id_pend')
                ->get(['l.*', DB::raw("coalesce(u.nama, concat(d.nama, ' (warga)')) as nama")]);
        }

        return $query->get(['l.*', 'u.nama']);
    }

    /**
     * Kirim WA uji sekarang ke warga berdasarkan NIK (nomor dari kolom telepon data penduduk).
     */
    public function uji_warga(): void
    {
        isCan('u');

        $nik = preg_replace('/\D+/', '', (string) $this->input->post('nik'));
        $pend = $nik !== '' ? DB::table('tweb_penduduk')->where('config_id', identitas('id'))->where('nik', $nik)->first(['id', 'nama', 'telepon']) : null;
        if (! $pend) {
            redirect_with('error', 'Penduduk dengan NIK itu tidak ditemukan.', ci_route('surat_tte_notifikasi'));

            return;
        }
        if (PesanSatima::nomorWa($pend->telepon) === null) {
            redirect_with('error', $pend->nama . ' belum punya nomor telepon yang sah di data penduduk.', ci_route('surat_tte_notifikasi'));

            return;
        }

        $hasil = PesanSatima::ujiWarga((int) $pend->id);
        if ($hasil === []) {
            redirect_with('error', 'Tidak ada yang dikirim. ' . PesanSatima::waBelumSiap(), ci_route('surat_tte_notifikasi'));

            return;
        }

        $h = $hasil[0];
        redirect_with($h['berhasil'] ? 'success' : 'error', 'WhatsApp ke ' . $pend->nama . ' (' . $h['tujuan'] . '): ' . ($h['berhasil'] ? 'terkirim.' : 'gagal (' . $h['keterangan'] . ').'), ci_route('surat_tte_notifikasi'));
    }

    /**
     * Nyalakan/matikan satu kanal (wa | email) untuk satu akun.
     */
    public function atur($id = '', $kanal = '', $nyala = ''): void
    {
        isCan('u');

        if (! in_array($kanal, ['wa', 'email'], true) || ! DB::table('user')->where('id', (int) $id)->exists()) {
            redirect_with('error', 'Data tidak ditemukan.', ci_route('surat_tte_notifikasi'));

            return;
        }

        PesanSatima::aturKanal((int) $id, $kanal, $nyala === '1');
        redirect_with('success', ($kanal === 'wa' ? 'WhatsApp' : 'Email') . ($nyala === '1' ? ' dinyalakan.' : ' dimatikan.'), ci_route('surat_tte_notifikasi'));
    }

    /**
     * Kirim pesan uji sekarang ke satu akun (mengabaikan pilihan "hanya yang tanpa aplikasi" dan sakelar kanal).
     */
    public function uji($id = ''): void
    {
        isCan('u');

        $penerima = PesanSatima::penerima([(int) $id])->first();
        if (! $penerima) {
            redirect_with('error', 'Akun tidak ditemukan atau tidak aktif.', ci_route('surat_tte_notifikasi'));

            return;
        }

        $hasil = PesanSatima::uji($penerima->id);
        if ($hasil === []) {
            $alasan = array_filter([PesanSatima::waBelumSiap(), PesanSatima::emailBelumSiap()]);
            redirect_with('error', 'Tidak ada yang dikirim. ' . ($penerima->nomor_wa || $penerima->email ? implode(' ', $alasan) : 'Akun ini belum punya nomor WA atau email.'), ci_route('surat_tte_notifikasi'));

            return;
        }

        $teks = implode(' ', array_map(static fn (array $h): string => ($h['kanal'] === 'wa' ? 'WhatsApp' : 'Email') . ' ke ' . $h['tujuan'] . ': ' . ($h['berhasil'] ? 'terkirim' : 'gagal (' . $h['keterangan'] . ')') . '.', $hasil));
        $semua = array_reduce($hasil, static fn (bool $c, array $h): bool => $c && $h['berhasil'], true);
        redirect_with($semua ? 'success' : 'error', $teks, ci_route('surat_tte_notifikasi'));
    }
}
