{{-- Satima: daftarkan service worker & tawarkan pemasangan aplikasi. Tidak aktif di anjungan (perangkat bersama). --}}
@php
    // Awalan jalur sebelum "layanan-mandiri/" sesuai alamat yang dibuka (dengan/tanpa index.php, subfolder)
    $pwa_jalur = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $pwa_posisi = strpos($pwa_jalur, '/layanan-mandiri');
    $pwa_awalan = $pwa_posisi !== false ? substr($pwa_jalur, 0, $pwa_posisi) . '/' : (parse_url(site_url(), PHP_URL_PATH) ?: '/');
@endphp
@unless ($cek_anjungan ?? false)
    {{-- $tawarkan = false: hanya daftarkan service worker (halaman masuk, agar tidak menutupi formulir) --}}
    <div class="pwa-pasang" id="pwa-pasang" hidden role="dialog" aria-live="polite" aria-labelledby="pwa-pasang-judul">
        <img src="{{ $pwa_awalan }}layanan-mandiri/ikon-aplikasi/192" alt="" class="pwa-pasang-ikon" width="44" height="44">
        <div class="pwa-pasang-teks">
            <strong id="pwa-pasang-judul">Pasang aplikasi Layanan Mandiri</strong>
            <span class="pwa-pasang-android">Buka lebih cepat langsung dari layar utama HP.</span>
            <span class="pwa-pasang-ios">Ketuk <svg class="pwa-ikon-bagikan" viewBox="0 0 24 24" aria-label="Bagikan" role="img"><path d="M12 3v12M7 8l5-5 5 5M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg> <b>Bagikan</b>, lalu <b>Tambahkan ke Layar Utama</b>.</span>
        </div>
        <button type="button" class="pwa-pasang-ya" id="pwa-pasang-ya">Pasang</button>
        <button type="button" class="pwa-pasang-tutup" id="pwa-pasang-tutup" aria-label="Tutup">&times;</button>
    </div>
    <script>
        (function() {
            if (!('serviceWorker' in navigator)) {
                return;
            }
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('{{ $pwa_awalan }}layanan-mandiri/sw.js', {
                    scope: '{{ $pwa_awalan }}layanan-mandiri/'
                }).catch(function(e) {
                    console.warn('Service worker Layanan Mandiri gagal didaftarkan:', e);
                });
            });

            var kotak = document.getElementById('pwa-pasang');
            var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
            var KUNCI = 'satima_pwa_tutup';
            var ditutup = false;
            try {
                ditutup = Date.now() - parseInt(localStorage.getItem(KUNCI) || '0', 10) < 14 * 864e5;
            } catch (e) {}
            if (standalone || ditutup || !kotak || !{{ ($tawarkan ?? true) ? 'true' : 'false' }}) {
                return;
            }

            function tutup() {
                kotak.hidden = true;
                try {
                    localStorage.setItem(KUNCI, String(Date.now()));
                } catch (e) {}
            }
            document.getElementById('pwa-pasang-tutup').addEventListener('click', tutup);

            var ua = window.navigator.userAgent;
            var ios = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            if (ios) {
                // Safari iOS tidak punya tombol pasang otomatis: tampilkan petunjuk Bagikan → Tambahkan ke Layar Utama
                kotak.classList.add('is-ios');
                setTimeout(function() { kotak.hidden = false; }, 1500);
                return;
            }

            var tawaran = null;
            window.addEventListener('beforeinstallprompt', function(e) {
                e.preventDefault();
                tawaran = e;
                kotak.hidden = false;
            });
            document.getElementById('pwa-pasang-ya').addEventListener('click', function() {
                if (!tawaran) {
                    return tutup();
                }
                tawaran.prompt();
                tawaran.userChoice.finally(function() {
                    tawaran = null;
                    kotak.hidden = true;
                });
            });
            window.addEventListener('appinstalled', function() {
                kotak.hidden = true;
            });
        })();
    </script>
@endunless
