@extends('admin.layouts.index')

@section('title')
    <h1>
        Format Surat TTE
        <small>Ubah Setelan</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ ci_route('surat_tte_format') }}">Format Surat TTE</a></li>
    <li class="active">Ubah Setelan</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="box box-info">
        <div class="box-header with-border">
            @include('admin.layouts.components.tombol_kembali', ['url' => ci_route('surat_tte_format'), 'label' => 'Format Surat TTE'])
        </div>
        {!! form_open($form_action, 'class="form-horizontal" id="validasi"') !!}
        <div class="box-body">
            <div class="form-group">
                <label class="col-sm-3 control-label">Format Surat</label>
                <div class="col-sm-7">
                    <p class="form-control-static"><b>{{ $format->nama }}</b> <span class="text-muted">({{ $format->kode_surat ?: '-' }})</span></p>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label">Lewat e-Surat Kabupaten</label>
                <div class="btn-group col-sm-7" data-toggle="buttons">
                    <label class="btn btn-info btn-sm col-xs-6 col-sm-5 col-lg-3 form-check-label {{ jecho((bool) $setelan->aktif, true, 'active') }}">
                        <input type="radio" name="aktif" class="form-check-input" value="1" {{ jecho((bool) $setelan->aktif, true, 'checked') }}> Ya
                    </label>
                    <label class="btn btn-info btn-sm col-xs-6 col-sm-5 col-lg-3 form-check-label {{ jecho((bool) $setelan->aktif, false, 'active') }}">
                        <input type="radio" name="aktif" class="form-check-input" value="0" {{ jecho((bool) $setelan->aktif, false, 'checked') }}> Tidak
                    </label>
                    <p class="help-block col-sm-12">Nomor surat diisi dari e-Surat kabupaten, tanpa register nomor desa dan tanpa verifikasi sekdes/kades bawaan.</p>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label">Perlu Persetujuan Kepala Dusun</label>
                <div class="btn-group col-sm-7" data-toggle="buttons">
                    <label class="btn btn-info btn-sm col-xs-6 col-sm-5 col-lg-3 form-check-label {{ jecho((bool) $setelan->pakai_kadus, true, 'active') }}">
                        <input type="radio" name="pakai_kadus" class="form-check-input" value="1" {{ jecho((bool) $setelan->pakai_kadus, true, 'checked') }}> Ya
                    </label>
                    <label class="btn btn-info btn-sm col-xs-6 col-sm-5 col-lg-3 form-check-label {{ jecho((bool) $setelan->pakai_kadus, false, 'active') }}">
                        <input type="radio" name="pakai_kadus" class="form-check-input" value="0" {{ jecho((bool) $setelan->pakai_kadus, false, 'checked') }}> Tidak
                    </label>
                    <p class="help-block col-sm-12">Berlaku untuk permohonan warga (jalur online). Surat yang dibuat admin langsung tidak lewat kadus, tetapi tetap wajib mencatat nomor dan tanggal pengantar.</p>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label" for="isian_dusun">Dusun Penentu Kepala Dusun</label>
                <div class="col-sm-7">
                    <select class="form-control input-sm select2" id="isian_dusun" name="isian_dusun">
                        <option value="">Dusun domisili pemohon (bawaan)</option>
                        @foreach ($daftarIsian as $kode => $label)
                            <option value="{{ $kode }}" @selected($setelan->isian_dusun === $kode)>Isian {{ $label }} {{ $kode }}</option>
                        @endforeach
                    </select>
                    <p class="help-block">Contoh: surat keterangan usaha diputus kadus dusun lokasi usaha, jadi pilih isian "Dusun Lokasi Usaha" (tipe Pilihan Referensi wilayah) setelah isian itu ditambahkan di Pengaturan Surat.</p>
                </div>
            </div>
            <div class="form-group">
                <label class="col-sm-3 control-label" for="placeholder_nomor">Placeholder Nomor (Pratinjau)</label>
                <div class="col-sm-7">
                    <input class="form-control input-sm" type="text" id="placeholder_nomor" name="placeholder_nomor" maxlength="100" placeholder="{{ $placeholder }}" value="{{ $setelan->placeholder_nomor }}">
                    <p class="help-block">Kosongkan untuk memakai setelan modul ({{ $placeholder }}). Hanya untuk pratinjau draf sebelum nomor e-Surat diisi.</p>
                </div>
            </div>
        </div>
        <div class="box-footer">
            <button type="reset" class="btn btn-social btn-danger btn-sm" onclick="reset_form($(this).val());"><i class="fa fa-times"></i> Batal</button>
            <button type="submit" class="btn btn-social btn-info btn-sm pull-right"><i class="fa fa-check"></i> Simpan</button>
        </div>
        </form>
    </div>
@endsection
