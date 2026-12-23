@extends('admin.auth.index')

@php
    preg_match('/(\d+)/', $errors?->first('email'), $matches);
    $second = $matches[0] ?? 0;
    $isProduction = app()->isProduction();
@endphp

@section('content')
    <form id="validasi" class="login-form" action="{{ $form_action }}" method="post">
        <div class="form-group">
            <label for="username" class="sg-label">Nama pengguna</label>
            <div class="sg-input">
                @include('admin.layouts.components.ikon', ['n' => 'user', 'k' => 'sg-ikon-isian'])
                <input
                    id="username"
                    name="username"
                    type="text"
                    autocomplete="username"
                    placeholder="contoh: operator"
                    @disabled($second)
                    class="form-username form-control required"
                    maxlength="100"
                    autofocus
                >
            </div>
        </div>
        <div class="form-group">
            <div class="sg-label-baris">
                <label for="password" class="sg-label">Kata sandi</label>
                <a href="{{ site_url('siteman/lupa_sandi') }}">Lupa kata sandi?</a>
            </div>
            <div class="sg-input sg-ada-mata">
                @include('admin.layouts.components.ikon', ['n' => 'lock', 'k' => 'sg-ikon-isian'])
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    placeholder="Kata sandi"
                    @disabled($second)
                    class="form-username form-control required"
                    maxlength="100"
                >
                <button type="button" class="sg-mata" id="checkbox" aria-label="Tampilkan kata sandi" aria-pressed="false" @disabled($second)>@include('admin.layouts.components.ikon', ['n' => 'eye', 'k' => 'sg-mata-buka'])@include('admin.layouts.components.ikon', ['n' => 'eye-off', 'k' => 'sg-mata-tutup'])</button>
            </div>
        </div>

        @if ($turnstile ?? false)
            @include('admin.auth.partials.turnstile', ['nonaktif' => (bool) $second])
        @elseif ($isProduction && setting('google_recaptcha'))
            <div class="sg-recaptcha">
                @if (app('captcha')->isV3())
                    {{-- reCAPTCHA v3 (invisible/score-based) --}}
                    {!! app('captcha')->displayV3('login') !!}
                @else
                    {{-- reCAPTCHA v2 (checkbox challenge) --}}
                    {!! app('captcha')->display() !!}
                @endif
            </div>
        @elseif ($isProduction)
            <div class="form-group">
                <label for="captcha_code" class="sg-label">Kode keamanan</label>
                <div class="sg-captcha">
                    <span class="sg-captcha-gambar"><img id="captcha" src="{{ site_url('captcha') }}" alt="Kode keamanan" /></span>
                    <button type="button" id="b-captcha" class="sg-ulang" title="Ganti gambar kode" aria-label="Ganti gambar kode" onclick="document.getElementById('captcha').src = '{{ site_url('captcha') }}?' + Math.random();">@include('admin.layouts.components.ikon', ['n' => 'refresh'])</button>
                    <input
                        id="captcha_code"
                        name="captcha_code"
                        type="text"
                        class="form-control required"
                        maxlength="6"
                        placeholder="Kode"
                        @disabled($second)
                        autocomplete="off"
                    />
                </div>
            </div>
        @endif

        <button type="submit" class="sg-tombol" @disabled($second)>Masuk ke dasbor @include('admin.layouts.components.ikon', ['n' => 'next'])</button>

        @if (setting('login_otp'))
            <div class="sg-atau">atau</div>
            <a href="{{ ci_route('siteman.otp.form_login_otp') }}" class="sg-tombol sg-tombol2" role="button">@include('admin.layouts.components.ikon', ['n' => 'phone']) Masuk dengan kode OTP</a>
        @endif
    </form>
@endsection

@push('js')
    @if (! ($turnstile ?? false) && $isProduction && setting('google_recaptcha'))
        @php
            $siteKey = $list_setting->firstWhere('key', 'google_recaptcha_site_key')?->value;
        @endphp

        {{-- Shared error handler untuk v2 dan v3 --}}
        <script>
            function recaptchaErrorCallback() {
                $.ajax({
                    url: '{{ site_url('siteman/matikan-captcha') }}',
                    type: 'post',
                    success: function(response) {
                        window.location.href = '{{ site_url('siteman') }}';
                    },
                    error: function(xhr, status, error) {
                        console.error('Error in captcha disabling request:', error);
                    }
                });
            }
        </script>

        @if (app('captcha')->isV3())
            {{-- reCAPTCHA v3 --}}
            {!! app('captcha')->renderJsV3('id', $siteKey, 'onRecaptchaV3Load') !!}
            <script>
                function onRecaptchaV3Load() {
                    try {
                        grecaptcha.execute('{{ $siteKey }}', {action: 'login'})
                            .then(function(token) { $('#g-recaptcha-response').val(token); })
                            .catch(recaptchaErrorCallback);
                    } catch (e) {
                        recaptchaErrorCallback();
                    }
                }
            </script>
        @else
            {{-- reCAPTCHA v2 --}}
            {!! app('captcha')->renderJs('id', true, 'recaptchaCallback') !!}
            <script>
                var recaptchaCallback = function() {
                    grecaptcha.render(document.querySelector('.g-recaptcha'), {
                        'sitekey': '{{ $siteKey }}',
                        'error-callback': recaptchaErrorCallback
                    });
                }
            </script>
        @endif
    @endif

    <script>
        function start_countdown() {
            let totalSeconds = {{ $second }};
            const timer = setInterval(function() {
                const minutes = Math.floor(totalSeconds / 60);
                const seconds = totalSeconds % 60;

                if (totalSeconds <= 0) {
                    clearInterval(timer);
                    location.reload();
                } else {
                    document.getElementById("countdown").innerHTML = `Terlalu banyak upaya masuk. Silakan coba lagi dalam ${minutes} menit ${seconds} detik.`;
                    totalSeconds--;
                }
            }, 1000);
        }

        $(document).ready(function() {
            var pass = $("#password");
            $('#checkbox').click(function() {
                var tampil = pass.attr('type') === "password";
                pass.attr('type', tampil ? 'text' : 'password');
                $(this).attr('aria-pressed', tampil ? 'true' : 'false')
                    .attr('aria-label', tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
            });
            if ($('#countdown').length) {
                start_countdown();
            }

            // Hapus localStorage untuk timer OTP login setiap kali halaman login utama dimuat.
            // Ini untuk memastikan timer direset jika pengguna kembali ke halaman ini
            // setelah gagal OTP atau membatalkan proses.
            localStorage.removeItem('otpLoginExpiry');
        });
    </script>
@endpush
