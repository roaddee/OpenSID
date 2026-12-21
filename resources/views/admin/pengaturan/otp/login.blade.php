@extends('admin.auth.index')

@section('judul', 'Masuk dengan kode OTP')
@section('keterangan', 'Masukkan email atau nama pengguna Anda. Kode OTP akan dikirim ke kontak akun.')

@section('content')
        <form id="validasi" class="login-form" action="{{ $form_action }}" method="POST">
            <div class="form-group">
                <label for="identifier" class="sg-label">Email atau nama pengguna</label>
                <div class="sg-input">
                    @include('admin.layouts.components.ikon', ['n' => 'user', 'k' => 'sg-ikon-isian'])
                    <input
                        id="identifier"
                        name="identifier"
                        type="text"
                        autocomplete="username"
                        placeholder="contoh: operator"
                        class="form-username form-control required"
                        maxlength="100"
                        required autofocus
                    >
                </div>
            </div>

            <button type="submit" class="sg-tombol">Kirim kode OTP @include('admin.layouts.components.ikon', ['n' => 'send'])</button>
        </form>

        <div class="sg-atau">atau</div>
        <a href="{{ site_url('siteman') }}" class="sg-tombol sg-tombol2">@include('admin.layouts.components.ikon', ['n' => 'lock']) Masuk dengan kata sandi</a>
@endsection
