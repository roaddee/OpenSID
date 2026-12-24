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

namespace Modules\ApiSatima\Models;

use App\Models\User;
use Laravel\Sanctum\HasApiTokens;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Akun pengguna OpenSID (admin, kades, kepala dusun) yang masuk lewat API. Turunan model inti supaya token Sanctum
 * tidak memerlukan perubahan pada App\Models\User.
 */
class ApiStaf extends User
{
    use HasApiTokens;

    protected $table = 'user';
}
