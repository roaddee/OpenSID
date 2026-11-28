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
 * Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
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
 * @copyright Hak Cipta 2016 - 2025 Perkumpulan Desa Digital Terbuka (https://opendesa.id)
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 *
 */

defined('BASEPATH') || exit('No direct script access allowed');

use Spatie\Image\Image;
use Spatie\Image\Manipulations;

class OgImage extends Web_Controller
{
    /**
     * Sajikan gambar Open Graph untuk artikel.
     *
     * Nama berkas bisa datang dari:
     *  - segmen URL lama  : /og-image/foto.jpg            (kompatibilitas mundur)
     *  - query baru       : /og-image?gambar=foto.jpg     (default; path tanpa
     *                       ekstensi gambar supaya tidak ditangani sebagai berkas
     *                       statis oleh OpenLiteSpeed/CyberPanel -> dulu 404 di WA/FB/TG)
     */
    public function show($filename = null)
    {
        if (! $filename) {
            $filename = $this->input->get('gambar', true);
        }

        if (! $filename) {
            show_404();
        }

        // Sanitasi nama berkas (cegah path traversal)
        $filename = basename($filename);

        // Hanya alfanumerik, strip, garis bawah, dan titik
        if (! preg_match('/^[\w\-.]+$/', $filename)) {
            show_404();
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            show_404();
        }

        $uploadDir     = FCPATH . 'desa/upload/artikel/';
        $cacheDir      = FCPATH . 'desa/upload/cache/';
        $realUploadDir = realpath($uploadDir);

        if ($realUploadDir === false) {
            show_404();
        }

        // Pastikan folder cache ada
        if (! is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }

        // Pilih sumber terbaik yang tersedia: sedang_ (880px) -> asli -> kecil_ (440px).
        // Dulu hanya memakai kecil_ -> gambar terlalu kecil untuk pratinjau 1200x630.
        $srcPath = null;

        foreach (['sedang_', '', 'kecil_'] as $prefix) {
            $candidate = realpath($uploadDir . $prefix . $filename);

            if ($candidate !== false
                && strpos($candidate, $realUploadDir) === 0
                && is_file($candidate)) {
                $srcPath = $candidate;
                break;
            }
        }

        if ($srcPath === null) {
            show_404();
        }

        // Cache sebagai JPG 1200x630. JPG dipilih (bukan PNG) karena foto yang
        // dikonversi ke PNG lossless sering > 600 KB -> WhatsApp membuang pratinjau.
        $cachedPath = $cacheDir . pathinfo($filename, PATHINFO_FILENAME) . '_og.jpg';

        if (! is_file($cachedPath)) {
            try {
                Image::load($srcPath)
                    ->fit(Manipulations::FIT_CROP, 1200, 630)
                    ->format('jpg')
                    ->quality(82)
                    ->save($cachedPath);
            } catch (Throwable $e) {
                log_message('error', 'OgImage conversion failed: ' . $e->getMessage());

                // Cadangan: sajikan gambar sumber apa adanya supaya pratinjau tetap muncul
                $this->streamFile($srcPath);

                return;
            }
        }

        $this->streamFile($cachedPath);
    }

    /**
     * Kirim berkas gambar ke browser/scraper dengan header cache panjang.
     */
    private function streamFile($path)
    {
        if (! is_file($path)) {
            show_404();
        }

        $mime = 'image/jpeg';
        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($ext === 'png') {
            $mime = 'image/png';
        } elseif ($ext === 'webp') {
            $mime = 'image/webp';
        }

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=31536000'); // Cache 1 tahun
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');

        readfile($path);

        exit;
    }
}
