<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul Surat TTE: menu Notifikasi WA & Email — status gateway WhatsApp/SMTP, kanal per perangkat desa (nyala/mati),
 * kirim uji, dan riwayat pengiriman.
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Modules\SuratTte\Services\PushSatima;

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
            'pushAktif'      => PushSatima::aktif(),
            'tanpaAplikasi'  => PesanSatima::hanyaTanpaAplikasi(),
            'penerima'       => PesanSatima::penerima(),
            'riwayat'        => DB::table(PesanSatima::TABEL_LOG . ' as l')
                ->leftJoin('user as u', 'u.id', '=', 'l.user_id')
                ->where('l.config_id', identitas('id'))
                ->orderByDesc('l.id')
                ->limit(50)
                ->get(['l.*', 'u.nama']),
        ]);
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
