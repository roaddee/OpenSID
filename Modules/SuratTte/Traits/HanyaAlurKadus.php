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

namespace Modules\SuratTte\Traits;

use Modules\SuratTte\Services\AlurDesa;

/**
 * Halaman yang hanya ada di alur verifikasi kepala dusun + e-Surat.
 */
trait HanyaAlurKadus
{
    protected function hanyaAlurKadus(): void
    {
        if (! AlurDesa::pakaiKadus()) {
            redirect_with('error', 'Halaman ini hanya untuk desa dengan alur Verifikasi Kepala Dusun + e-Surat.', ci_route('beranda'));
        }
    }
}
