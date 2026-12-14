{{-- Satima: PWA Layanan Mandiri — dipasang di <head> halaman masuk & halaman warga --}}
@php
    // Awalan jalur sebelum "layanan-mandiri/" sesuai alamat yang dibuka (dengan/tanpa index.php, subfolder)
    $pwa_jalur = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $pwa_posisi = strpos($pwa_jalur, '/layanan-mandiri');
    $pwa_awalan = $pwa_posisi !== false ? substr($pwa_jalur, 0, $pwa_posisi) . '/' : (parse_url(site_url(), PHP_URL_PATH) ?: '/');
    $pwa_nama = 'Mandiri ' . ($desa['nama_desa'] ?? '');
@endphp
<link rel="manifest" href="{{ $pwa_awalan }}layanan-mandiri/manifest.webmanifest">
<meta name="application-name" content="{{ $pwa_nama }}">
<meta name="mobile-web-app-capable" content="yes">
{{-- iPhone/iPad (Safari): buka layar penuh dari layar utama, ikon & judul aplikasi --}}
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ $pwa_nama }}">
<meta name="format-detection" content="telephone=no">
<link rel="apple-touch-icon" href="{{ $pwa_awalan }}layanan-mandiri/ikon-aplikasi/180">
<link rel="icon" type="image/png" sizes="192x192" href="{{ $pwa_awalan }}layanan-mandiri/ikon-aplikasi/192">
