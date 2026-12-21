@extends('admin.auth.index')

@section('judul', 'Lupa kata sandi')
@section('keterangan', 'Masukkan email akun Anda. Tautan untuk mengatur ulang sandi akan dikirim ke sana.')

@section('content')
    @if (empty(setting('email_notifikasi')) && empty(setting('telegram_notifikasi')))
        <div class="alert alert-warning">
            <h5>Tautan lupa sandi tidak dapat digunakan karena email atau telegram belum diatur di sistem.</h5>
            <p>
                Jika Anda mempunyai akses ke server, ikuti petunjuk <a href="https://panduan.opendesa.id/opensid/halaman-administrasi#siteman" target="_blank" rel="noopener">Panduan Lupa Sandi</a>.
            </p>
            <p style="margin-top: 6px;">Jika tidak mempunyai akses ke server, hubungi pihak yang mengelola server. Pelanggan SiapPakai atau Pengguna Diskominfo yang PKS dengan OpenDesa dapat menghubungi DevOps OpenDesa untuk dibantu.</p>
        </div>
        <a href="{{ site_url('siteman') }}" class="sg-tombol sg-tombol2">@include('admin.layouts.components.ikon', ['n' => 'back']) Kembali ke halaman masuk</a>
    @else
        <form id="validasi" class="login-form" action="<?= site_url('siteman/kirim_lupa_sandi') ?>" method="post">
            <div class="form-group">
                <label for="email" class="sg-label">Email pengguna</label>
                <div class="sg-input">
                    @include('admin.layouts.components.ikon', ['n' => 'mail', 'k' => 'sg-ikon-isian'])
                    <input id="email" name="email" type="text" placeholder="nama@contoh.id" autocomplete="email" class="form-control required" autofocus>
                </div>
            </div>

            @if ($turnstile ?? false)
                @include('admin.auth.partials.turnstile')
            @else
                <div class="form-group">
                    <label for="captcha_code" class="sg-label">Kode keamanan</label>
                    <div class="sg-captcha">
                        <span class="sg-captcha-gambar"><img id="captcha" src="<?= site_url('captcha') ?>" alt="Kode keamanan" /></span>
                        <button type="button" id="b-captcha" class="sg-ulang" title="Ganti gambar kode" aria-label="Ganti gambar kode" onclick="document.getElementById('captcha').src = '<?= site_url('captcha') ?>?' + Math.random();">@include('admin.layouts.components.ikon', ['n' => 'refresh'])</button>
                        <input
                            id="captcha_code"
                            name="captcha_code"
                            type="text"
                            class="form-control"
                            maxlength="6"
                            placeholder="Kode"
                            autocomplete="off"
                            required
                        />
                    </div>
                </div>
            @endif

            <button type="submit" class="sg-tombol">Kirim tautan atur ulang @include('admin.layouts.components.ikon', ['n' => 'send'])</button>
            <div class="sg-atau">atau</div>
            <a href="{{ site_url('siteman') }}" class="sg-tombol sg-tombol2">@include('admin.layouts.components.ikon', ['n' => 'back']) Kembali ke halaman masuk</a>
        </form>
    @endif
@endsection

@push('js')
    @unless ($turnstile ?? false)
        <script>
            $('#b-captcha').click();
        </script>
    @endunless
@endpush
