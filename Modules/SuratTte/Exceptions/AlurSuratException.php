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


namespace Modules\SuratTte\Exceptions;

use RuntimeException;

/**
 * Aksi alur surat TTE ditolak (tahap tidak sesuai, data wajib kosong, bukan dusunnya). Pesannya aman
 * ditampilkan ke pengguna, baik di halaman web maupun di API.
 */
class AlurSuratException extends RuntimeException
{
}
