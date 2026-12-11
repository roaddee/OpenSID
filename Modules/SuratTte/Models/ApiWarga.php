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

namespace Modules\SuratTte\Models;

use App\Models\PendudukMandiri;
use Laravel\Sanctum\HasApiTokens;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Akun Layanan Mandiri (NIK + PIN) yang masuk lewat API. Turunan model inti supaya token Sanctum tidak memerlukan
 * perubahan pada App\Models\PendudukMandiri.
 */
class ApiWarga extends PendudukMandiri
{
    use HasApiTokens;

    protected $table = 'tweb_penduduk_mandiri';
}
