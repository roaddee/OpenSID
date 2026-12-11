@include('admin.layouts.components.datetime_picker')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Antrean Kepala Dusun
        <small>Periksa Permohonan</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ ci_route('surat_tte_kadus') }}">Antrean Kepala Dusun</a></li>
    <li class="active">Periksa Permohonan</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="row">
        <div class="col-md-7">
            <div class="box box-info">
                <div class="box-header with-border">
                    @include('admin.layouts.components.tombol_kembali', ['url' => ci_route('surat_tte_kadus'), 'label' => 'Antrean Kepala Dusun'])
                    <span class="label label-default pull-right" style="font-size: 13px;">{{ $surat->tahap->label() }}</span>
                </div>
                <div class="box-body">
                    <table class="table table-bordered table-striped">
                        <tr><th style="width: 35%">Surat</th><td>{{ $namaSurat }}</td></tr>
                        <tr><th>Pemohon</th><td>{{ $pemohon->nama ?? '-' }}</td></tr>
                        <tr><th>NIK</th><td>{{ $pemohon->nik ?? '-' }}</td></tr>
                        <tr><th>Alamat</th><td>{{ $pemohon->alamat_sekarang ?? '' }} {{ isset($pemohon->dusun) ? 'Dusun ' . $pemohon->dusun . ', RW ' . $pemohon->rw . ', RT ' . $pemohon->rt : '' }}</td></tr>
                        <tr><th>Dusun Penentu</th><td><b>{{ $surat->dusun ?? 'tidak diketahui' }}</b></td></tr>
                        <tr><th>Tanggal Ajuan</th><td>{{ tgl_indo2($surat->created_at) }}</td></tr>
                        <tr><th>Keterangan Warga</th><td>{{ $permohonan->keterangan ?? '-' }}</td></tr>
                        @foreach ($isian as $label => $nilai)
                            <tr><th>{{ $label }}</th><td>{{ $nilai }}</td></tr>
                        @endforeach
                    </table>

                    @if (!empty($syarat))
                        <h4>Syarat</h4>
                        <ul>
                            @foreach ($syarat as $item)
                                <li>{{ $item['nama'] }}:
                                    @if (!empty($item['dokumen_id']))
                                        <a href="{{ ci_route('surat_tte_kadus.syarat', [$surat->id, $item['dokumen_id']]) }}" target="_blank">{{ $item['dokumen'] }} <i class="fa fa-external-link"></i></a>
                                    @else
                                        {{ $item['dokumen'] }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">Riwayat</h3></div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <thead><tr><th>Waktu</th><th>Aksi</th><th>Oleh</th><th>Catatan</th></tr></thead>
                        <tbody>
                            @foreach ($jejak as $log)
                                <tr>
                                    <td>{{ tgl_indo2($log->created_at) }}</td>
                                    <td>{{ str_replace('_', ' ', $log->aksi) }}</td>
                                    <td>{{ $log->oleh_user_id ? $namaPengguna[$log->oleh_user_id] ?? 'Pengguna #' . $log->oleh_user_id : ($log->oleh_penduduk_id ? 'Warga' : 'Sistem') }}</td>
                                    <td>{{ $log->catatan }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-md-5">
            @if ($menunggu && $bolehPutus)
                @if ($atasNama)
                    <div class="callout callout-warning">
                        <p>Dusun <b>{{ $surat->dusun ?? '(tidak diketahui)' }}</b> belum punya akun kepala dusun. Putusan Anda dicatat <b>atas nama kepala dusun</b>.</p>
                    </div>
                @endif
                <div class="box box-success">
                    <div class="box-header with-border"><h3 class="box-title">Setujui</h3></div>
                    {!! form_open(ci_route('surat_tte_kadus.setujui', $surat->id), 'id="form-setujui"') !!}
                    <div class="box-body">
                        <div class="form-group">
                            <label for="nomor_pengantar">Nomor Surat Pengantar Kadus</label>
                            <input type="text" class="form-control input-sm required" id="nomor_pengantar" name="nomor_pengantar" maxlength="100" placeholder="mis. 120/DJP/XII/2026">
                            <p class="help-block">Nomor surat pengantar dari kadus, bukan nomor surat desa. Nomor surat diisi admin dari e-Surat kabupaten.</p>
                        </div>
                        <div class="form-group">
                            <label for="tanggal_pengantar">Tanggal Surat Pengantar</label>
                            <div class="input-group input-group-sm date">
                                <div class="input-group-addon"><i class="fa fa-calendar"></i></div>
                                <input type="text" class="form-control input-sm required tgl" id="tanggal_pengantar" name="tanggal_pengantar" value="{{ $hariIni }}" placeholder="dd-mm-yyyy">
                            </div>
                        </div>
                    </div>
                    <div class="box-footer">
                        <button type="submit" class="btn btn-social btn-success btn-sm pull-right"><i class="fa fa-check"></i> Setujui &amp; Teruskan ke Admin</button>
                    </div>
                    </form>
                </div>

                <div class="box box-danger">
                    <div class="box-header with-border"><h3 class="box-title">Tolak</h3></div>
                    {!! form_open(ci_route('surat_tte_kadus.tolak', $surat->id), 'id="form-tolak"') !!}
                    <div class="box-body">
                        <div class="form-group">
                            <label for="alasan">Alasan Penolakan</label>
                            <textarea class="form-control input-sm required" id="alasan" name="alasan" rows="3" maxlength="1000" placeholder="Alasan akan dikirim ke warga"></textarea>
                            <p class="help-block">Warga bisa memperbaiki lalu mengajukan ulang; permohonan akan kembali ke antrean ini.</p>
                        </div>
                    </div>
                    <div class="box-footer">
                        <button type="submit" class="btn btn-social btn-danger btn-sm pull-right"><i class="fa fa-times"></i> Tolak</button>
                    </div>
                    </form>
                </div>
            @elseif ($menunggu)
                <div class="callout callout-info">
                    <p>{{ $alasanTidakBoleh ?: 'Anda hanya dapat melihat permohonan ini.' }}</p>
                    @if ($kadus->isNotEmpty())
                        <p>Kepala dusun: {{ $kadus->pluck('nama')->implode(', ') }}</p>
                    @endif
                </div>
            @endif

            <div class="box box-default">
                <div class="box-header with-border"><h3 class="box-title">Keputusan Kepala Dusun</h3></div>
                <div class="box-body">
                    <table class="table table-condensed">
                        <thead><tr><th>Putaran</th><th>Status</th><th>Pengantar / Alasan</th><th>Oleh</th></tr></thead>
                        <tbody>
                            @forelse ($putaran as $item)
                                <tr>
                                    <td>{{ $item->putaran }}</td>
                                    <td>{{ ucfirst($item->status) }}</td>
                                    <td>
                                        @if ($item->status === 'setuju')
                                            {{ $item->nomor_pengantar }} ({{ $item->tanggal_pengantar?->format('d-m-Y') }})
                                        @else
                                            {{ $item->alasan }}
                                        @endif
                                    </td>
                                    <td>
                                        {{ $item->diputus_oleh ? $namaPengguna[$item->diputus_oleh] ?? '#' . $item->diputus_oleh : '-' }}
                                        @if ($item->atas_nama_kadus)
                                            <small class="text-muted">(atas nama kadus)</small>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4">-</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
