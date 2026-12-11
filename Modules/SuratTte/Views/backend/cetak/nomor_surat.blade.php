{{-- Modul Surat TTE (C4): kolom nomor untuk format surat yang lewat e-Surat kabupaten. --}}
<div class="form-group">
    <input type="hidden" name="id_surat" value="{{ $surat['id'] }}">
    <label class="col-sm-3 control-label" for="nomor">Nomor dari e-Surat kabupaten</label>
    <div class="col-sm-5">
        <input id="nomor" class="form-control input-sm" type="text" maxlength="100" placeholder="mis. 400.12.3.2/2254/DESA_KEKERAN" name="nomor" value="{{ old('nomor', '') }}">
        <p class="help-block small">
            Daftarkan surat di e-Surat kabupaten, lalu tempel nomornya di sini persis seperti dari e-Surat.
            Boleh dikosongkan untuk tinjau draf, tetapi <strong>wajib diisi sebelum Cetak PDF</strong>.
            Nomor register desa tidak dipakai untuk surat ini.
        </p>
    </div>
    <div class="col-sm-4">
        <p class="help-block"><span class="label label-primary"><i class="fa fa-certificate"></i> Surat TTE Kabupaten</span></p>
    </div>
</div>
