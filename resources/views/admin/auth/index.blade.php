<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>{{ setting('login_title') . ' ' . ucwords(setting('sebutan_desa')) . ($header['nama_desa'] ? ' ' . $header['nama_desa'] : '') . get_dynamic_title_page_from_path() }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#f3e2cc">
    {{-- Satima: tampilan masuk admin "Gerbang" (candi bentar). Ikon SVG sebaris, tanpa Bootstrap/Font Awesome. --}}
    <link rel="preload" href="{{ asset('fonts/fraunces/fraunces-latin-600-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/plus-jakarta-sans/plus-jakarta-sans-latin-600-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/satima-font.css') }}">
    {{-- ?v= berkas: memaksa peramban/Cloudflare mengambil CSS baru setiap kali berkas berubah --}}
    <link rel="stylesheet" href="{{ asset('css/satima-masuk-admin.css') }}?v={{ @filemtime(public_path('assets/css/satima-masuk-admin.css')) ?: AmbilVersi() }}">
    @if (is_file('desa/pengaturan/siteman/siteman.css'))
        <link rel='stylesheet' href="{{ base_url('desa/pengaturan/siteman/siteman.css') }}">
    @endif
    <link rel="shortcut icon" href="{{ favico_desa() }}" />
    <script src="{{ asset('bootstrap/js/jquery.min.js') }}"></script>
    <script src="{{ asset('js/jquery.validate.min.js') }}"></script>
    <script src="{{ asset('js/validasi.js') }}"></script>
    <script src="{{ asset('js/localization/messages_id.js') }}"></script>
    <script src="{{ asset('js/sweetalert2/sweetalert2.all.min.js') }}"></script>
    @include('admin.layouts.components.token')
</head>

@php
    $sebutan_desa = ucwords(setting('sebutan_desa'));
    $tanggal = \Carbon\Carbon::now()->locale('id')->translatedFormat('l, d F Y');
@endphp

<body class="sg-body">
    <div class="sg-langit" aria-hidden="true"></div>
    <div class="sg-tanah" aria-hidden="true"></div>
    <div class="sg-gerbang" aria-hidden="true">
        @include('admin.auth.partials.gerbang', ['sisi' => 'kiri'])
        @include('admin.auth.partials.gerbang', ['sisi' => 'kanan'])
    </div>

    <main class="sg-isi">
        <div class="sg-tengah">
        <header class="sg-kepala">
            <span class="sg-tgl"><i></i> {{ $tanggal }}</span>
            <a href="{{ site_url() }}" class="sg-logo-tautan" title="Ke halaman depan website">
                <img src="{{ gambar_desa($header['logo']) }}" alt="Logo {{ $sebutan_desa }} {{ $header['nama_desa'] }}" class="sg-logo">
            </a>
            <h1 class="sg-judul">{{ $sebutan_desa }} <em>{{ $header['nama_desa'] }}</em></h1>
            <p class="sg-wil">{{ ucwords(setting('sebutan_kecamatan')) }} {{ $header['nama_kecamatan'] }} · {{ ucwords(setting('sebutan_kabupaten')) }} {{ $header['nama_kabupaten'] }}</p>
        </header>

        <section class="sg-kartu">
            <h2 class="sg-kartu-judul">@yield('judul', 'Masuk sebagai pengelola')</h2>
            <p class="sg-kartu-sub">@yield('keterangan', 'Akun operator, kepala dusun, atau perangkat desa.')</p>

            @if ($errors?->any())
                <div class="sg-pesan sg-pesan-galat" role="alert">
                    @include('admin.layouts.components.ikon', ['n' => 'alert'])
                    <div>
                        @foreach ($errors->all() as $item)
                            @if (str_contains($item, 'Terlalu banyak upaya masuk.'))
                                <p id="countdown">{{ $item }}</p>
                            @else
                                <p>{{ $item }}</p>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($notif = session('notif'))
                <div class="sg-pesan sg-pesan-galat" role="alert">
                    @include('admin.layouts.components.ikon', ['n' => 'alert'])
                    <div><p>{{ $notif }}</p></div>
                </div>
            @endif

            @yield('content')

            @if (setting('tte') && ($logo_bsre ?? false))
                <div class="sg-bsre"><img src="{{ $logo_bsre }}" alt="Tanda tangan elektronik BSrE"></div>
            @endif
        </section>

        <footer class="sg-kaki">
            <a href="{{ site_url() }}">@include('admin.layouts.components.ikon', ['n' => 'back']) Kembali ke website</a>
            <span class="sg-titik" aria-hidden="true"></span>
            @include('admin.layouts.components.versi', ['warna' => '#6f625a', 'latar' => 'rgba(255,253,249,.75)'])
        </footer>
        </div>
    </main>

    @stack('js')

    <script>
        // Satima: pengaman "pas satu layar". Bila isi tetap lebih tinggi dari layar (zoom/skala Windows,
        // kotak Turnstile, pesan galat), kecilkan seluruh kolom tengah agar halaman tidak perlu digulir.
        (function() {
            var isi = document.querySelector('.sg-isi');
            var tengah = document.querySelector('.sg-tengah');
            if (!isi || !tengah || !('zoom' in tengah.style)) {
                return;
            }

            function pas() {
                tengah.style.zoom = '';
                var gaya = getComputedStyle(isi);
                var ruang = isi.clientHeight - parseFloat(gaya.paddingTop) - parseFloat(gaya.paddingBottom);
                var tinggi = tengah.offsetHeight;
                if (tinggi > ruang && ruang > 0) {
                    tengah.style.zoom = Math.max(0.6, Math.floor(ruang / tinggi * 1000) / 1000);
                }
            }

            pas();
            window.addEventListener('resize', pas);
            window.addEventListener('load', pas);
            if (window.MutationObserver) {
                var tunda;
                new MutationObserver(function(catatan) {
                    // abaikan perubahan zoom milik .sg-tengah sendiri (agar tidak berulang tanpa henti)
                    if (catatan.every(function(c) { return c.target === tengah && c.type === 'attributes'; })) {
                        return;
                    }
                    clearTimeout(tunda);
                    tunda = setTimeout(pas, 50);
                }).observe(tengah, {childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class']});
            }
        })();
    </script>

</body>

</html>
