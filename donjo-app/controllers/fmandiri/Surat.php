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

defined('BASEPATH') || exit('No direct script access allowed');

use App\Events\Surat\PermohonanSuratSubmitted;
use App\Libraries\TinyMCE;
use App\Models\DokumenHidup;
use App\Models\FormatSurat;
use App\Models\LogSurat;
use App\Models\Penduduk;
use App\Models\PermohonanSurat;
use App\Models\SyaratSurat;
use App\Services\LayananSuratCetakService;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\Printer;

class Surat extends Mandiri_Controller
{
    protected TinyMCE $tinymce;

    private LayananSuratCetakService $layananSuratCetak;

    public function __construct()
    {
        parent::__construct();

        $this->tinymce           = new TinyMCE();
        $this->layananSuratCetak = new LayananSuratCetakService();
    }

    public function index()
    {
        if ($this->input->is_ajax_request()) {
            $printer = $this->print_connector();

            $query = PermohonanSurat::with([
                'logSurat:id,tte',
                'surat:id,nama',
            ])
                ->without(['penduduk'])
                ->belumDiambil()
                ->whereIdPemohon($this->is_login->id_pend);

            return datatables($query)
                ->addIndexColumn()
                ->addColumn('aksi', function ($item) use ($printer) {
                    $aksi = '';
                    // Satima: C8 — permohonan jalur e-Surat: status sesuai posisi surat (kadus/admin/TTE) dan tombol unduh PDF ber-TTE
                    $aksiTte = \App\Satima\SuratTte\TitikSurat::pakai()->aksiPermohonanWarga($item);

                    if ($aksiTte !== null) {
                        $aksi .= $aksiTte;
                    } elseif ($item->status == 0) {
                        $url = site_url("layanan-mandiri/surat/buat/{$item->id}");
                        $aksi .= "<a href='{$url}' class='btn btn-social bg-navy btn-sm' title='Lengkapi Surat' style='width: 170px'><i class='fa fa-info-circle'></i>Lengkapi Surat</a> ";
                    } elseif ($item->status == 1) {
                        $aksi .= "<a class='btn btn-social btn-info btn-sm btn-proses' title='Surat {$item->statusPermohonan}' style='width: 170px'><i class='fa fa-spinner'></i>{$item->statusPermohonan}</a> ";
                    } elseif ($item->status == 2) {
                        $aksi .= "<a class='btn btn-social bg-purple btn-sm btn-proses' title='Surat {$item->statusPermohonan}' style='width: 170px'><i class='fa fa-edit'></i>{$item->statusPermohonan}</a> ";
                    } elseif ($item->status == 3) {
                        $aksi .= "<a class='btn btn-social bg-orange btn-sm btn-proses' title='Surat {$item->statusPermohonan}' style='width: 170px'><i class='fa fa-thumbs-o-up'></i>{$item->statusPermohonan}</a> ";
                    } elseif ($item->status == 4) {
                        $aksi .= "<a class='btn btn-social btn-success btn-sm btn-proses' title='Surat {$item->statusPermohonan}' style='width: 170px'><i class='fa fa-check'></i>{$item->statusPermohonan}</a> ";
                    } else {
                        $aksi .= "
                            <a class='btn btn-social btn-danger btn-sm btn-proses' title='Surat {$item->statusPermohonan}' style='width: 170px'><i class='fa fa-times'></i>{$item->statusPermohonan}</a>
                            <button title='Keterangan' class='btn bg-orange btn-sm keterangan' data-toggle='popover' data-trigger='focus' data-content='{$item->keterangan}'><i class='fa fa-info-circle'></i></button>
                        ";
                    }

                    if (in_array($item->status, ['0', '1'])) {
                        $url = site_url(MANDIRI . "/surat/proses/{$item->id}");
                        $aksi .= "<a href='{$url}' title='Batalkan Surat' class='btn bg-maroon btn-sm'><i class='fa fa-times'></i></a> ";
                    }

                    if ($item->no_antrian && $this->cek_anjungan && $printer) {
                        $url = site_url(MANDIRI . "/surat/cetak_no_antrian/{$item->no_antrian}");
                        $aksi .= "<a href='{$url}' class='btn btn-social btn-sm bg-navy' title='Cetak No. Antrean'><i class='fa fa-print'></i>No. Antrean</a> ";
                    }

                    if ($aksiTte === null && $item->status == 3 && $item->logSurat?->last()?->tte != null) {
                        $url = site_url("layanan-mandiri/surat/cetak/{$item->logSurat?->last()?->id}");
                        $aksi .= "<a href='{$url}' class='btn bg-fuchsia btn-sm' title='Cetak Surat PDF' target='_blank'><i class='fa fa-file-pdf-o'></i></a>";
                    }

                    return $aksi;
                })
                ->editColumn('no_antrian', static fn ($item) => get_antrian($item->no_antrian))
                ->editColumn('created_at', static fn ($item) => tgl_indo2($item->created_at))
                ->rawColumns(['aksi'])
                ->make();
        }

        return view('layanan_mandiri.surat.permohonan');
    }

    public function arsip()
    {
        if ($this->input->is_ajax_request()) {
            $isTte = setting('tte');
            // Satima: C8 — arsip warga lewat jembatan Surat TTE (surat jalur e-Surat tampil setelah ber-TTE, juga di arsip pemohon)
            $titik = \App\Satima\SuratTte\TitikSurat::pakai();

            return datatables(
                $titik->saringArsipWarga(
                    LogSurat::with(['formatSurat', 'pamong'])->whereNull('deleted_at'),
                    (int) $this->is_login->id_pend
                )
            )
                ->addIndexColumn()
                ->addColumn('aksi', static function ($item) use ($isTte, $titik) {
                    $aksi = '';

                    if ($titik->bolehUnduhWarga($item) ?? $isTte) { // Satima: C8
                        $url = site_url("layanan-mandiri/surat/cetak/{$item->id}");
                        $aksi .= "<a href='{$url}' class='btn bg-fuchsia btn-sm' title='Cetak Surat PDF' target='_blank'><i class='fa fa-file-pdf-o'></i></a>";
                    }

                    return $aksi;
                })
                ->editColumn('tanggal', static fn ($item) => tgl_indo2($item->tanggal))
                ->rawColumns(['aksi'])
                ->make();
        }

        return view('layanan_mandiri.surat.arsip');
    }

    public function buat($id = '')
    {
        $id_pend    = $this->is_login->id_pend;
        $permohonan = [];
        // Cek hanya status = 0 (belum lengkap) yg boleh di ubah
        if ($id) {
            $obj = PermohonanSurat::where(['id' => $id, 'id_pemohon' => $id_pend, 'status' => 0])->first();

            if (! $obj) {
                redirect('layanan-mandiri/surat/buat');
            }
            $permohonan  = $obj->toArray();
            $form_action = ci_route("layanan-mandiri/surat/form/{$id}");
        } else {
            $form_action = ci_route('layanan-mandiri/surat/form');
        }

        $data = [
            'menu_surat_mandiri'   => FormatSurat::kunci(0)->siapCetak()->mandiri()->get(),
            'menu_dokumen_mandiri' => SyaratSurat::get()->toArray(),
            'permohonan'           => $permohonan,
            'form_action'          => $form_action,
        ];

        return view('layanan_mandiri.surat.buat', $data);
    }

    public function cek_syarat()
    {
        if ($this->input->is_ajax_request()) {
            $idPermohonan = $this->input->get_post('id_permohonan');
            $idSurat      = $this->input->get_post('id_surat');

            $syaratPermohonan = PermohonanSurat::find($idPermohonan)->syarat ?? '';
            $suratMaster      = FormatSurat::find($idSurat)->syarat_surat ?? '';
            $syaratSuratList  = json_decode($suratMaster, true) ?? [];
            $dokumen          = DokumenHidup::where('id_pend', $this->is_login->id_pend)->get()->toArray();

            $syaratSurat = SyaratSurat::get()
                ->filter(static fn ($val) => in_array($val['ref_syarat_id'], $syaratSuratList))
                ->all();

            return datatables($syaratSurat)
                ->addColumn('pilihan_syarat', fn ($item) => view(
                    view: 'layanan_mandiri.surat.pilihan_syarat',
                    data: [
                        'dokumen'           => $dokumen,
                        'syarat_permohonan' => is_array($syaratPermohonan)
                            ? $syaratPermohonan
                            : (json_decode($syaratPermohonan, true) ?? []),
                        'syarat_id'    => $item->ref_syarat_id,
                        'cek_anjungan' => $this->cek_anjungan,
                    ],
                ))
                ->rawColumns(['pilihan_syarat'])
                ->addIndexColumn()
                ->skipPaging()
                ->make();
        }

        show_404();
    }

    public function form($id = '')
    {
        $id_pend                        = $this->is_login->id_pend;
        $post                           = $this->input->post() ?: $this->session->data_permohonan;
        $this->session->data_permohonan = $post;

        if ($id) {
            $permohonan = PermohonanSurat::where(['id' => $id, 'id_pemohon' => $id_pend, 'status' => 0])->first();
            if (! $permohonan || ! $post) {
                return redirect('layanan-mandiri/surat/buat');
            }
            $data = [
                'permohonan' => $permohonan->toArray(),
                'isian_form' => json_encode($permohonan->isian_form, JSON_THROW_ON_ERROR),
                'id_surat'   => $permohonan->id_surat,
            ];
        } else {
            if (! $post) {
                return redirect('layanan-mandiri/surat/buat');
            }
            $data = [
                'permohonan' => null,
                'isian_form' => null,
                'id_surat'   => $post['id_surat'],
            ];
        }

        $surat    = FormatSurat::find($data['id_surat']);
        $penduduk = Penduduk::find($id_pend) ?? show_404();

        $penandatangan     = $this->tinymce->formPenandatangan();
        $data['pamong']    = $penandatangan['penandatangan'];
        $data['atas_nama'] = $penandatangan['atas_nama'];

        $data = array_merge($data, [
            'url'          => $surat->url_surat,
            'individu'     => $penduduk->toArray(),
            'anggota'      => $penduduk?->keluarga?->anggota?->toArray(),
            'surat_url'    => rtrim($_SERVER['REQUEST_URI'], '/clear'),
            'form_action'  => route('layanan-mandiri.surat.kirim', $permohonan['id']),
            'cek_anjungan' => $this->cek_anjungan,
            'mandiri'      => 1,
        ]);

        $this->get_data_untuk_form($surat->url_surat, $data);

        return view('layanan_mandiri.surat.form', $data);
    }

    public function kirim($id = ''): void
    {
        $data_permohonan = $this->session->data_permohonan;

        $post = $this->input->post();

        // Satima: pemohon selalu warga yang sedang login, bukan nilai `nik` dari form
        // (cegah mengajukan/menimpa permohonan atas nama penduduk lain).
        $id_pend     = (int) $this->is_login->id_pend;
        $post['nik'] = $id_pend;

        $data = [
            'config_id'   => identitas('id'),
            'id_pemohon'  => $id_pend,
            'id_surat'    => FormatSurat::where('url_surat', $post['url_surat'])->first()->id,
            'isian_form'  => $post,
            'status'      => 1, // Selalu 1 bagi penggun layanan mandiri
            'keterangan'  => $this->security->xss_clean($data_permohonan['keterangan']),
            'no_hp_aktif' => bilangan($data_permohonan['no_hp_aktif'] ?? $post['no_hp_aktif']),
            'syarat'      => $data_permohonan['syarat'],
            'updated_at'  => date('Y-m-d H:i:s'),
        ];

        if ($id) {
            // Satima: hanya permohonan milik sendiri yang masih perlu dilengkapi (sama dengan syarat di form()).
            PermohonanSurat::where(['id' => $id, 'id_pemohon' => $id_pend, 'status' => 0])->firstOrFail()->update($data);
        } else {
            $data['created_at'] = $data['updated_at'];

            $permohonan = PermohonanSurat::create($data);
            $surat      = $permohonan->load('surat')->surat;

            // Satima: guard 'penduduk' mengembalikan PendudukMandiri (akun PIN), event butuh model Penduduk.
            $penduduk = Penduduk::find($id_pend);

            // Notifikasi gagal tidak boleh membatalkan permohonan yang sudah tersimpan.
            if ($penduduk && $surat) {
                try {
                    event(new PermohonanSuratSubmitted($permohonan, $penduduk, $surat));
                } catch (Throwable $e) {
                    log_message('error', 'Notifikasi permohonan surat gagal: ' . $e->getMessage());
                }
            }
        }

        $this->session->unset_userdata('data_permohonan');

        redirect('layanan-mandiri/permohonan-surat');
    }

    public function proses($id = ''): void
    {
        $permohanan = PermohonanSurat::with(['surat'])
            ->where('id', $id)
            ->milikPenduduk($this->is_login->id_pend)
            ->firstOrFail();

        $permohanan->status = PermohonanSurat::DIBATALKAN;
        $permohanan->save();

        $isi = 'Penduduk atas nama : ' . $this->is_login->nama . ' - Telah membatalkan permohonan surat ' . $permohanan->surat->nama;
        $this->kirim_notifikasi_admin('verifikasi_operator', $isi, 'Pembatalan Permohanan Surat - ' . $permohanan->surat->nama);

        redirect('layanan-mandiri/permohonan-surat');
    }

    public function cetak_no_antrian(string $no_antrian): void
    {
        try {
            $connector = new NetworkPrintConnector($this->cek_anjungan['printer_ip'], $this->cek_anjungan['printer_port'], 5);
            $printer   = new Printer($connector);

            $printer->initialize();
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setTextSize(2, 2);
            $printer->setEmphasis(true);
            $printer->text('ANJUNGAN MANDIRI');
            $printer->setEmphasis(false);
            $printer->feed(1);

            $printer->setTextSize(1, 1);
            $printer->text("SELAMAT DATANG \n");
            $printer->text('NOMOR ANTREAN ANDA');
            $printer->feed();

            $printer->setTextSize(4, 4);
            $printer->text(get_antrian($no_antrian));
            $printer->feed();

            $printer->setTextSize(1, 1);
            $printer->text("TERIMA KASIH \n");
            $printer->text('ANDA TELAH MENUNGGU');
            $printer->feed();

            $printer->cut();
        } catch (Exception $e) {
            log_message('error', $e->getMessage());

            redirect($_SERVER['HTTP_REFERER']);
        } finally {
            if (isset($printer)) {
                $printer->close();
            }
        }

        redirect($_SERVER['HTTP_REFERER']);
    }

    public function cetak($id)
    {
        // Satima: C8 — surat jalur e-Surat hanya boleh diunduh setelah ber-TTE; unduhan pertama dicatat
        $titik = \App\Satima\SuratTte\TitikSurat::pakai();
        $surat = $titik->suratWarga((int) $id, (int) $this->is_login->id_pend)
            ?? $this->layananSuratCetak->milikPenduduk($id, $this->is_login->id_pend);
        if ($titik->bolehUnduhWarga($surat) === false) {
            show_404();
        }

        // Cek ada file
        if (file_exists(FCPATH . LOKASI_ARSIP . $surat->nama_surat)) {
            $titik->diunduhWarga($surat, (int) $this->is_login->id_pend); // Satima: C8

            return ambilBerkas($surat->nama_surat, $this->controller, null, LOKASI_ARSIP, true);
        }
        echo 'Berkas tidak ditemukan';
    }

    public function nomor_surat_duplikat(): void
    {
        $hasil = LogSurat::isDuplikat('log_surat', $_POST['nomor'], $_POST['url']);
        echo $hasil ? 'false' : 'true';
    }

    protected function print_connector()
    {
        // Satima: cek_anjungan berupa array (kosong bila bukan anjungan) — jangan coba sambung ke printer tanpa alamat
        $anjungan = $this->cek_anjungan;
        if (empty($anjungan) || empty($anjungan['printer_ip'])) {
            return false;
        }

        try {
            $connector = new NetworkPrintConnector($anjungan['printer_ip'], $anjungan['printer_port'], 5);
        } catch (Exception $e) {
            log_message('error', $e->getMessage());

            return false;
        }

        return $connector;
    }

    private function get_data_untuk_form($url, array &$data): void
    {
        // Panggil 1 penduduk berdasarkan datanya sendiri
        $data['penduduk'] = [$data['periksa']['penduduk']];

        $data['surat_terakhir'] = LogSurat::lastNomerSurat($url);

        $surat = FormatSurat::where('url_surat', $url)->first();

        if (! $surat) {
            show_404();
        }

        $data['surat']              = $surat->toArray();
        $data['input']              = $this->input->post();
        $data['input']['nomor']     = $data['surat_terakhir']['no_surat_berikutnya'];
        $data['format_nomor_surat'] = FormatSurat::format_penomoran_surat($data);
    }
}
