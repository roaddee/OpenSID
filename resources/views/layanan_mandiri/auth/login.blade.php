@extends('layanan_mandiri.auth.index')

@php
    $kb = jecho($cek_anjungan['keyboard'] == 1, true, 'kbvnumber');
@endphp

@section('content')
    <form id="validasi" autocomplete="off" action="{{ $form_action }}" method="post" class="login-form sl-form">
        <div class="form-group form-login sl-field">
            <label for="nik" class="sl-label">NIK</label>
            <div class="sl-input">
                @include('admin.layouts.components.ikon', ['n' => 'id', 'k' => 'sl-input-ikon'])
                <input type="text" inputmode="numeric" autocomplete="off" id="nik" class="form-control angka required {!! $kb !!}" name="nik" maxlength="16" placeholder="16 digit sesuai KTP">
            </div>
        </div>
        {{-- Hidden input for UUID from local storage --}}
        <input type="hidden" name="anjungan_uuid" id="anjungan_uuid">
        <div class="form-group form-login sl-field">
            <div class="sl-label-row">
                <label for="pin" class="sl-label">PIN</label>
                <a href="{{ site_url('layanan-mandiri/lupa-pin') }}" class="sl-link">Lupa PIN?</a>
            </div>
            <div class="sl-input">
                @include('admin.layouts.components.ikon', ['n' => 'lock', 'k' => 'sl-input-ikon'])
                <input
                    type="password"
                    inputmode="numeric"
                    autocomplete="off"
                    class="form-control angka required sl-pin {!! $kb !!}"
                    name="password"
                    placeholder="6 digit"
                    id="pin"
                    maxlength="6"
                >
                <button type="button" class="sl-eye" id="checkbox" aria-label="Tampilkan PIN" aria-pressed="false">@include('admin.layouts.components.ikon', ['n' => 'eye', 'k' => 'sl-eye-on'])@include('admin.layouts.components.ikon', ['n' => 'eye-off', 'k' => 'sl-eye-off'])</button>
            </div>
        </div>
        <div class="form-group">
            <button type="submit" class="btn sl-btn sl-btn-primary">Masuk</button>
        </div>

        <div class="sl-divider"><span>atau</span></div>

        <div class="sl-actions" id="anjungan-button-container">
            <a href="{{ site_url('layanan-mandiri/masuk-ektp') }}" class="btn sl-btn sl-btn-ghost">@include('admin.layouts.components.ikon', ['n' => 'card']) Masuk dengan e-KTP</a>
        </div>

        @if (setting('tampilkan_pendaftaran'))
            <p class="sl-switch">Belum punya akun? <a href="{{ site_url('layanan-mandiri/daftar') }}">Daftar di sini</a></p>
        @endif
    </form>
@endsection

@if (class_exists(\Modules\Anjungan\Models\Anjungan::class))
    @include('layanan_mandiri.auth.anjungan-ajax')
@endif

@push('script')
    <script type="text/javascript">
        $('document').ready(function() {
            var pass = $("#pin");
            $('#checkbox').click(function() {
                var tampil = pass.attr('type') === 'password';
                pass.attr('type', tampil ? 'text' : 'password');
                $(this).attr('aria-pressed', tampil).attr('aria-label', tampil ? 'Sembunyikan PIN' : 'Tampilkan PIN');
            });
        });
    </script>
@endpush
