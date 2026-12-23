@extends('admin.auth.index')

@section('judul', 'Atur ulang kata sandi')
@section('keterangan', 'Buat kata sandi baru untuk akun Anda.')

@section('content')
    <form id="validasi" class="login-form" action="<?= site_url('siteman/verifikasi_sandi') ?>" method="post">
        <div class="form-group">
            <label for="email" class="sg-label">Email pengguna</label>
            <div class="sg-input">
                @include('admin.layouts.components.ikon', ['n' => 'mail', 'k' => 'sg-ikon-isian'])
                <input id="email" type="text" value="<?= $email ?>" class="form-control" readonly>
            </div>
            <input type="hidden" name="email" value="<?= $email ?>">
            <input type="hidden" name="token" value="<?= $token ?>">
        </div>
        <div class="form-group">
            <label for="password" class="sg-label">Kata sandi baru</label>
            <div class="sg-input">
                @include('admin.layouts.components.ikon', ['n' => 'lock', 'k' => 'sg-ikon-isian'])
                <input id="password" name="password" type="password" placeholder="Kata sandi baru" autocomplete="new-password" class="form-control required pwdLengthNist">
            </div>
        </div>
        <div class="form-group">
            <label for="password_confirmation" class="sg-label">Ulangi kata sandi baru</label>
            <div class="sg-input">
                @include('admin.layouts.components.ikon', ['n' => 'lock', 'k' => 'sg-ikon-isian'])
                <input id="password_confirmation" name="password_confirmation" type="password" placeholder="Ketik ulang" autocomplete="new-password" class="form-control required pwdLengthNist">
            </div>
        </div>
        <button type="submit" class="sg-tombol">Simpan kata sandi baru</button>
    </form>
@endsection
