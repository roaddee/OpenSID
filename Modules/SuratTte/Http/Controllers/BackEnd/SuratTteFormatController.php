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


use App\Models\FormatSurat;
use Illuminate\Support\Facades\View;
use Modules\SuratTte\Database\Seeders\SettingSeeder;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Services\IsianFormat;
use Modules\SuratTte\Traits\HanyaAlurKadus;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Setelan per format surat: format mana yang lewat e-Surat kabupaten, perlu persetujuan kadus,
 * dan isian mana yang menentukan dusun penyetuju.
 *
 * Sengaja tidak memakai AdminModulController: modul ini bukan modul langganan OpenDesa, jadi
 * pemeriksaan aktivasi premium di ModulTrait tidak berlaku.
 */
class SuratTteFormatController extends Admin_Controller
{
    use HanyaAlurKadus;

    public $modul_ini           = 'surat-tte';
    public $sub_modul_ini       = 'surat-tte-format';
    public $kategori_pengaturan = SettingSeeder::KATEGORI;
    public $aliasController     = 'surat_tte_format';

    public function __construct()
    {
        parent::__construct();
        isCan('b');
        $this->hanyaAlurKadus();
    }

    public function index()
    {
        return view('surattte::backend.format.index', [
        ]);
    }

    public function datatables()
    {
        if (! $this->input->is_ajax_request()) {
            return show_404();
        }

        $setelan = SuratTteFormat::get()->keyBy('format_surat_id');
        $jalur   = $this->input->post_get('jalur');

        $query = FormatSurat::query()
            ->whereIn('jenis', FormatSurat::TINYMCE)
            ->when($jalur === '1', static fn ($query) => $query->whereIn('id', $setelan->where('aktif', true)->keys()->all() ?: [0]))
            ->when($jalur === '0', static fn ($query) => $query->whereNotIn('id', $setelan->where('aktif', true)->keys()->all()));

        return datatables()->of($query)
            ->addIndexColumn()
            ->addColumn('aksi', static function ($row): string {
                if (! can('u')) {
                    return '';
                }

                return View::make('admin.layouts.components.buttons.edit', [
                    'url' => "surat_tte_format/form/{$row->id}",
                ])->render();
            })
            ->addColumn('jalur_tte', static function ($row) use ($setelan): string {
                $item = $setelan->get($row->id);

                return $item?->aktif
                    ? '<span class="label label-success">e-Surat Kabupaten</span>'
                    : '<span class="label label-default">Bawaan</span>';
            })
            ->addColumn('persetujuan_kadus', static function ($row) use ($setelan): string {
                $item = $setelan->get($row->id);
                if (! $item?->aktif) {
                    return '-';
                }

                if (! $item->pakai_kadus) {
                    return 'Tidak';
                }

                return 'Ya, ' . e($item->isian_dusun ? 'dusun dari isian ' . $item->isian_dusun : 'dusun domisili pemohon');
            })
            ->editColumn('mandiri', static fn ($row): string => $row->mandiri ? 'Ya' : 'Tidak')
            ->rawColumns(['aksi', 'jalur_tte'])
            ->make();
    }

    public function form($id = '')
    {
        isCan('u');

        $format  = FormatSurat::whereIn('jenis', FormatSurat::TINYMCE)->findOrFail((int) $id);
        $setelan = SuratTteFormat::firstOrNew(['format_surat_id' => $format->id], [
            'aktif'       => false,
            'pakai_kadus' => true,
        ]);

        return view('surattte::backend.format.form', [
            'format'       => $format,
            'setelan'      => $setelan,
            'daftarIsian'  => $this->daftarIsian($format),
            'placeholder'  => setting('satima_surat_tte_placeholder') ?: '........',
            'form_action'  => ci_route('surat_tte_format.update', $format->id),
        ]);
    }

    public function update($id = ''): void
    {
        isCan('u');

        $format = FormatSurat::whereIn('jenis', FormatSurat::TINYMCE)->findOrFail((int) $id);

        $isianDusun = trim((string) $this->input->post('isian_dusun'));
        if ($isianDusun !== '' && ! array_key_exists($isianDusun, $this->daftarIsian($format))) {
            redirect_with('error', 'Isian penentu dusun tidak ada di form surat ini', ci_route('surat_tte_format.form', $format->id));
        }

        $data = [
            'aktif'             => (int) (bool) $this->input->post('aktif'),
            'pakai_kadus'       => (int) (bool) $this->input->post('pakai_kadus'),
            'isian_dusun'       => $isianDusun !== '' ? $isianDusun : null,
            'placeholder_nomor' => mb_substr(trim(strip_tags((string) $this->input->post('placeholder_nomor'))), 0, 100) ?: null,
        ];

        if (SuratTteFormat::updateOrCreate(['format_surat_id' => $format->id], $data)) {
            $pesan = 'Berhasil menyimpan setelan ' . $format->nama;
            if ($data['aktif'] && IsianFormat::pastikan($format->id, IsianFormat::isianPengantar()) > 0) {
                $pesan .= '. Isian Nomor Pengantar dan Tanggal Pengantar ditambahkan ke form surat; letakkan kode [form_nomor_pengantar] dan [form_tanggal_pengantar] di template surat.';
            }

            redirect_with('success', $pesan);
        }

        redirect_with('error', 'Gagal menyimpan setelan ' . $format->nama);
    }

    /**
     * Isian form surat yang bisa menjadi penentu dusun: kode => label.
     *
     * @return array<string, string>
     */
    private function daftarIsian(FormatSurat $format): array
    {
        $daftar = [];

        foreach ((array) ($format->kode_isian ?? []) as $isian) {
            $kode = $isian->kode ?? null;
            if (! is_string($kode) || $kode === '') {
                continue;
            }

            $daftar[$kode] = trim(($isian->nama ?? $kode) . ' (' . ($isian->tipe ?? '-') . ')');
        }

        return $daftar;
    }
}
