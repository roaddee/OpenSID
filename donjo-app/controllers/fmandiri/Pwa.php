<?php

/*
 * Satima: Layanan Mandiri sebagai Progressive Web App (PWA).
 *
 * Menyajikan manifest, service worker, ikon aplikasi (dari logo desa) dan halaman luring,
 * sehingga Layanan Mandiri bisa dipasang di layar utama Android maupun iPhone.
 * Semua bersifat publik (tanpa masuk) karena peramban memintanya sebelum warga masuk.
 */

defined('BASEPATH') || exit('No direct script access allowed');

class Pwa extends MY_Controller
{
    /**
     * Ukuran ikon yang boleh diminta (piksel). 180 = apple-touch-icon.
     */
    private const UKURAN = [180, 192, 512];

    private const WARNA_TEMA = '#0f4f33';
    private const WARNA_LATAR = '#f2f5f1';

    /**
     * Naikkan bila isi service worker berubah agar cache lama dibuang.
     */
    private const VERSI_CACHE = 'satima-mandiri-v1';

    public function manifest(): void
    {
        $desa  = identitas();
        $sebut = ucwords((string) setting('sebutan_desa'));
        $nama  = trim($sebut . ' ' . ($desa?->nama_desa ?? ''));
        $ikon  = [];

        foreach ([192, 512] as $ukuran) {
            $ikon[] = ['src' => $this->jalur("layanan-mandiri/ikon-aplikasi/{$ukuran}"), 'sizes' => "{$ukuran}x{$ukuran}", 'type' => 'image/png', 'purpose' => 'any'];
            $ikon[] = ['src' => $this->jalur("layanan-mandiri/ikon-aplikasi/{$ukuran}/maskable"), 'sizes' => "{$ukuran}x{$ukuran}", 'type' => 'image/png', 'purpose' => 'maskable'];
        }

        $manifest = [
            'id'               => $this->jalur('layanan-mandiri/beranda'),
            'name'             => trim('Layanan Mandiri ' . $nama),
            'short_name'       => trim(mb_strimwidth('Mandiri ' . (($desa?->nama_desa ?? '') ?: $sebut), 0, 15, '')),
            'description'      => 'Ajukan surat, pantau permohonan, dan kirim pesan ke kantor ' . strtolower($sebut) . ' dari ponsel.',
            'lang'             => 'id',
            'dir'              => 'ltr',
            'start_url'        => $this->jalur('layanan-mandiri/beranda') . '?sumber=pwa',
            'scope'            => $this->jalur('layanan-mandiri/'),
            'display'          => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation'      => 'portrait',
            'theme_color'      => self::WARNA_TEMA,
            'background_color' => self::WARNA_LATAR,
            'categories'       => ['government', 'productivity'],
            'icons'            => $ikon,
            'shortcuts'        => [
                ['name' => 'Ajukan surat', 'url' => $this->jalur('layanan-mandiri/surat/buat'), 'icons' => [['src' => $this->jalur('layanan-mandiri/ikon-aplikasi/192'), 'sizes' => '192x192']]],
                ['name' => 'Permohonan saya', 'url' => $this->jalur('layanan-mandiri/permohonan-surat'), 'icons' => [['src' => $this->jalur('layanan-mandiri/ikon-aplikasi/192'), 'sizes' => '192x192']]],
                ['name' => 'Pesan', 'url' => $this->jalur('layanan-mandiri/pesan-masuk'), 'icons' => [['src' => $this->jalur('layanan-mandiri/ikon-aplikasi/192'), 'sizes' => '192x192']]],
            ],
        ];

        $this->kirim('application/manifest+json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 3600);
    }

    public function sw(): void
    {
        $data = [
            'versi'   => self::VERSI_CACHE,
            'luring'  => $this->jalur('layanan-mandiri/offline'),
            'aset'    => $this->asetTanpaVersi(''),
            'prefetch' => [
                $this->jalur('layanan-mandiri/offline'),
                $this->asetTanpaVersi('css/satima-mandiri.css'),
                $this->asetTanpaVersi('css/satima-login.css'),
                $this->asetTanpaVersi('css/satima-font.css'),
                $this->asetTanpaVersi('fonts/plus-jakarta-sans/plus-jakarta-sans-latin-400-normal.woff2'),
                $this->asetTanpaVersi('fonts/plus-jakarta-sans/plus-jakarta-sans-latin-800-normal.woff2'),
            ],
        ];

        $js = '/* Service worker Layanan Mandiri (Satima) */' . "\n"
            . 'const SATIMA = ' . json_encode($data, JSON_UNESCAPED_SLASHES) . ";\n"
            . file_get_contents(public_path('assets/js/satima-mandiri-sw.js'));

        // Tanpa Service-Worker-Allowed: cakupan bawaan = folder sw.js (…/layanan-mandiri/).
        $this->kirim('application/javascript', $js, 0);
    }

    public function ikon($ukuran = 192, $jenis = 'any'): void
    {
        $ukuran   = in_array((int) $ukuran, self::UKURAN, true) ? (int) $ukuran : 192;
        $maskable = $jenis === 'maskable';
        $logo     = $this->berkasLogo();
        $etag     = '"' . md5($logo . '|' . @filemtime($logo) . "|{$ukuran}|{$jenis}|2") . '"';

        if (trim((string) $this->input->server('HTTP_IF_NONE_MATCH')) === $etag) {
            $this->output->set_status_header(304);
            $this->output->set_header('ETag: ' . $etag);

            return;
        }

        $png = $this->buatIkon($logo, $ukuran, $maskable);
        if ($png === null) {
            // GD tidak tersedia: sajikan logo apa adanya
            $png = (string) @file_get_contents($logo);
        }

        $this->output->set_header('ETag: ' . $etag);
        $this->kirim('image/png', $png, 604800);
    }

    public function offline(): void
    {
        $desa = identitas();

        view('layanan_mandiri.pwa.offline', [
            'desa'  => $desa,
            'logo'  => $this->jalur('layanan-mandiri/ikon-aplikasi/192'),
            'sebut' => ucwords((string) setting('sebutan_desa')),
        ]);
    }

    private function kirim(string $tipe, string $isi, int $detik): void
    {
        $this->output
            ->set_content_type($tipe)
            ->set_header('Cache-Control: ' . ($detik > 0 ? "public, max-age={$detik}" : 'no-cache, max-age=0'))
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($isi);
    }

    /**
     * Jalur absolut (tanpa domain) agar manifest & service worker tetap benar di instalasi subfolder.
     */
    private function jalur(string $uri): string
    {
        return self::awalan() . $uri;
    }

    /**
     * Awalan jalur sebelum "layanan-mandiri/" menurut alamat yang sedang dibuka (mis. "/", "/index.php/",
     * "/desa/"), agar manifest, cakupan service worker, dan halaman selalu cocok, dengan atau tanpa index.php.
     */
    public static function awalan(): string
    {
        $jalur = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $posisi = strpos($jalur, '/layanan-mandiri');

        if ($posisi !== false) {
            return substr($jalur, 0, $posisi) . '/';
        }

        return parse_url(site_url(), PHP_URL_PATH) ?: '/';
    }

    private function asetTanpaVersi(string $uri): string
    {
        return parse_url(base_url('assets/' . $uri), PHP_URL_PATH) ?: '/assets/' . $uri;
    }

    private function berkasLogo(): string
    {
        $logo = identitas('logo');
        $path = $logo ? gambar_desa($logo, false, true) : '';

        if (! $path || ! is_file($path)) {
            foreach ([base_path('assets/files/logo/opensid_logo.png'), public_path('assets/files/logo/opensid_logo.png'), public_path('assets/images/opensid.png')] as $cadangan) {
                if (is_file($cadangan)) {
                    return $cadangan;
                }
            }
        }

        return (string) $path;
    }

    /**
     * Logo desa di tengah kanvas persegi berlatar putih (maskable: latar hijau tema & ruang aman 20%).
     */
    private function buatIkon(string $berkas, int $ukuran, bool $maskable): ?string
    {
        if (! function_exists('imagecreatetruecolor') || ! is_file($berkas)) {
            return null;
        }

        $data = @file_get_contents($berkas);
        $src  = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $src) {
            return null;
        }

        $kanvas = imagecreatetruecolor($ukuran, $ukuran);
        imagealphablending($kanvas, true);
        imagesavealpha($kanvas, true);

        if ($maskable) {
            [$r, $g, $b] = sscanf(self::WARNA_TEMA, '#%02x%02x%02x');
            imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, $r, $g, $b));
            // Lingkaran putih di zona aman (radius 40%) tempat logo diletakkan
            $putih = imagecolorallocate($kanvas, 255, 255, 255);
            imagefilledellipse($kanvas, intdiv($ukuran, 2), intdiv($ukuran, 2), (int) round($ukuran * 0.74), (int) round($ukuran * 0.74), $putih);
            $ruang = (int) round($ukuran * 0.46);
        } else {
            imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));
            $ruang = (int) round($ukuran * 0.8);
        }

        $w     = imagesx($src);
        $h     = imagesy($src);
        $skala = min($ruang / max(1, $w), $ruang / max(1, $h));
        $tw    = max(1, (int) round($w * $skala));
        $th    = max(1, (int) round($h * $skala));

        imagecopyresampled($kanvas, $src, intdiv($ukuran - $tw, 2), intdiv($ukuran - $th, 2), 0, 0, $tw, $th, $w, $h);

        ob_start();
        imagepng($kanvas, null, 9);

        return (string) ob_get_clean();
    }
}
