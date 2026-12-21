@extends('admin.auth.index')

@section('judul', 'Verifikasi dua langkah')
@section('keterangan', 'Masukkan 6 digit kode verifikasi yang dikirim kepada Anda.')

@section('content')
    <form id="validasi" class="login-form" action="{{ $form_action }}" method="post">
        <div class="form-group">
            <label for="oneTimePassword" class="sg-label">Kode verifikasi</label>
            <div class="sg-input">
                @include('admin.layouts.components.ikon', ['n' => 'lock', 'k' => 'sg-ikon-isian'])
                <input
                    id="oneTimePassword"
                    name="oneTimePassword"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    placeholder="6 digit"
                    class="form-username form-control required"
                    minlength="6"
                    maxlength="6"
                    autofocus
                >
            </div>
        </div>

        <button type="submit" class="sg-tombol">Masuk @include('admin.layouts.components.ikon', ['n' => 'next'])</button>
    </form>
@endsection
