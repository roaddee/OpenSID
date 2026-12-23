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

use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Services\AlurDesa;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pilihan alur surat desa (sekali). Tampilannya ada di Pengaturan Surat > tab Alur Surat.
 */
class SuratTteAlurController extends Admin_Controller
{
    public $modul_ini     = 'layanan-surat';
    public $sub_modul_ini = 'pengaturan-surat';

    public function __construct()
    {
        parent::__construct();
        isCan('u');
    }

    public function pilih(): void
    {
        $kembali = ci_route('surat_master.pengaturan') . '#alur';

        if (! is_super_admin()) {
            redirect_with('error', 'Hanya super admin yang bisa memilih alur surat desa.', $kembali);
        }
        if ((string) $this->input->post('paham') !== '1') {
            redirect_with('error', 'Centang pernyataan persetujuan dulu sebelum mengunci alur surat.', $kembali);
        }

        $alur = (string) $this->input->post('alur');

        try {
            AlurDesa::pilih($alur, (string) (ci_auth()->nama ?: ci_auth()->username));
        } catch (AlurSuratException $e) {
            redirect_with('error', $e->getMessage(), $kembali);
        }

        redirect_with('success', 'Alur surat desa dikunci: ' . AlurDesa::LABEL[$alur] . '.', $kembali);
    }
}
