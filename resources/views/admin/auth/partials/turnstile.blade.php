{{--
    Satima: Cloudflare Turnstile sebagai pemeriksa utama, captcha gambar 6 huruf sebagai cadangan otomatis.
    Captcha muncul bila skrip Turnstile tidak termuat dalam beberapa detik, widget galat, peramban tidak didukung,
    pengguna memilih tautan "Pakai kode captcha", atau server sebelumnya tidak bisa menghubungi Cloudflare.
    Hanya di-include bila controller sudah memastikan Turnstile aktif (Turnstile::aktif() dihitung di controller,
    karena Secret Key disembunyikan dari view). $nonaktif (bool, opsional) mengunci isian saat batas salah masuk.
--}}
@php
    $pakaiTurnstile = ! App\Satima\Turnstile\Turnstile::sedangCadangan();
    $nonaktif = $nonaktif ?? false;
@endphp

@if ($pakaiTurnstile)
    <div class="sg-turnstile" id="verifikasi-turnstile">
        <div id="cf-turnstile"></div>
        <div class="sg-turnstile-bawah">
            <small id="turnstile-status">Memeriksa keamanan Cloudflare…</small>
            <small><a href="#" id="pakai-captcha">Tidak muncul? Pakai kode</a></small>
        </div>
    </div>
@endif

<div id="verifikasi-captcha" class="sg-cadangan" @if ($pakaiTurnstile) style="display: none;" @endif>
    <p class="sg-cadangan-ket">@include('admin.layouts.components.ikon', ['n' => 'alert'])<span><strong>Mode cadangan.</strong> Pemeriksaan Cloudflare tidak dipakai, ketik 6 huruf pada gambar.</span></p>
    <div class="sg-captcha">
        <span class="sg-captcha-gambar">
            <img id="captcha" @if (! $pakaiTurnstile) src="{{ site_url('captcha') }}" @endif data-src="{{ site_url('captcha') }}" alt="Kode keamanan" />
        </span>
        <button type="button" id="b-captcha" class="sg-ulang" title="Ganti gambar kode" aria-label="Ganti gambar kode">@include('admin.layouts.components.ikon', ['n' => 'refresh'])</button>
        <input
            id="captcha_code"
            name="captcha_code"
            type="text"
            class="form-control required"
            maxlength="6"
            placeholder="Kode"
            aria-label="Kode keamanan 6 huruf"
            autocomplete="off"
            @disabled($pakaiTurnstile || $nonaktif)
        />
    </div>
</div>

@push('js')
    <script>
        (function() {
            var gambar = document.getElementById('captcha');

            document.getElementById('b-captcha').addEventListener('click', function(e) {
                e.preventDefault();
                gambar.src = gambar.getAttribute('data-src') + '?' + Math.random();
            });
        })();
    </script>

    @if ($pakaiTurnstile)
        <script>
            (function() {
                var sudahCadangan = false;
                var widgetId = null;
                var nonaktif = {{ $nonaktif ? 'true' : 'false' }};
                var status = document.getElementById('turnstile-status');
                var form = document.getElementById('cf-turnstile').closest('form');

                function pakaiCaptcha() {
                    if (sudahCadangan) {
                        return;
                    }
                    sudahCadangan = true;
                    clearTimeout(batasMuat);

                    try {
                        if (widgetId !== null && window.turnstile) {
                            window.turnstile.remove(widgetId);
                        }
                    } catch (e) {}

                    document.getElementById('verifikasi-turnstile').style.display = 'none';
                    document.getElementById('verifikasi-captcha').style.display = '';

                    var gambar = document.getElementById('captcha');
                    gambar.src = gambar.getAttribute('data-src') + '?' + Math.random();

                    var isian = document.getElementById('captcha_code');
                    if (!nonaktif) {
                        isian.disabled = false;
                    }
                }

                window.satimaPakaiCaptcha = pakaiCaptcha;

                // Skrip Cloudflare tidak termuat dalam 8 detik (internet putus / diblokir) -> captcha.
                var batasMuat = setTimeout(pakaiCaptcha, 8000);

                window.satimaTurnstileSiap = function() {
                    clearTimeout(batasMuat);
                    if (sudahCadangan) {
                        return;
                    }

                    try {
                        widgetId = window.turnstile.render('#cf-turnstile', {
                            sitekey: @json(App\Satima\Turnstile\Turnstile::siteKey()),
                            language: 'id',
                            callback: function() {
                                status.textContent = 'Terverifikasi.';
                            },
                            'expired-callback': function() {
                                status.textContent = 'Verifikasi kedaluwarsa, memeriksa ulang…';
                                window.turnstile.reset(widgetId);
                            },
                            'timeout-callback': function() {
                                window.turnstile.reset(widgetId);
                            },
                            'error-callback': function() {
                                pakaiCaptcha();
                                return true;
                            },
                            'unsupported-callback': pakaiCaptcha
                        });
                    } catch (e) {
                        pakaiCaptcha();
                    }
                };

                // Muat skrip Cloudflare setelah halaman selesai dimuat, supaya Cloudflare yang lambat/menggantung tidak
                // menahan halaman. Gagal dimuat -> captcha.
                function muatSkrip() {
                    var skrip = document.createElement('script');
                    skrip.src = @json(App\Satima\Turnstile\Turnstile::SCRIPT_URL . '?render=explicit&onload=satimaTurnstileSiap');
                    skrip.async = true;
                    skrip.onerror = pakaiCaptcha;
                    document.head.appendChild(skrip);
                }

                if (document.readyState === 'complete') {
                    muatSkrip();
                } else {
                    window.addEventListener('load', muatSkrip);
                }

                document.getElementById('pakai-captcha').addEventListener('click', function(e) {
                    e.preventDefault();
                    pakaiCaptcha();
                });

                form.addEventListener('submit', function(e) {
                    if (sudahCadangan) {
                        return;
                    }

                    var token = form.querySelector('[name="cf-turnstile-response"]');
                    if (!token || !token.value) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        status.textContent = 'Tunggu tanda centang Cloudflare muncul, lalu tekan tombol lagi.';
                        status.className = 'text-danger';
                    }
                }, true);
            })();
        </script>
    @endif
@endpush
