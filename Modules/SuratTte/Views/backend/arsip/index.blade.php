@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Arsip Surat TTE
        <small>{{ $dusun === null ? 'semua dusun' : 'dusun ' . $dusun->implode(', ') }}</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Arsip Surat TTE</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="box box-info">
        <div class="box-header with-border">
            <div class="row">
                <div class="col-sm-3">
                    <input type="text" class="form-control input-sm" id="nomor_pengantar" name="nomor_pengantar" placeholder="Cari nomor pengantar" maxlength="100">
                </div>
                <div class="col-sm-3">
                    <select class="form-control input-sm select2" id="dusun" name="dusun">
                        <option value="">Semua Dusun</option>
                        @foreach ($dusun ?? $daftarDusun as $item)
                            <option value="{{ $item }}">{{ $item }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-2">
                    <select class="form-control input-sm select2" id="tahun" name="tahun">
                        <option value="">Semua Tahun</option>
                        @foreach ($daftarTahun as $item)
                            <option value="{{ $item }}">{{ $item }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="box-body">
            <p class="text-muted">Surat yang sudah ditandatangani elektronik lewat e-Surat kabupaten. @if ($dusun !== null) Tampil surat yang diputus dusun Anda (mis. lokasi usaha) dan surat warga yang berdomisili di dusun Anda. @endif</p>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="tabeldata">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th class="padat">AKSI</th>
                            <th>NOMOR E-SURAT</th>
                            <th>TANGGAL TTE</th>
                            <th>PENDUDUK</th>
                            <th>SURAT</th>
                            <th>DUSUN</th>
                            <th>PENGANTAR</th>
                            <th class="padat">TAHAP</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            var TableData = $('#tabeldata').DataTable({
                responsive: true,
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ ci_route('surat_tte_arsip.datatables') }}",
                    method: 'POST',
                    data: function(req) {
                        req.nomor_pengantar = $('#nomor_pengantar').val();
                        req.dusun = $('#dusun').val();
                        req.tahun = $('#tahun').val();
                    }
                },
                columns: [
                    { data: 'DT_RowIndex', class: 'padat', searchable: false, orderable: false },
                    { data: 'aksi', class: 'aksi', searchable: false, orderable: false },
                    { data: 'nomor', name: 'satima_surat_tte.nomor', searchable: true, orderable: true },
                    { data: 'tanggal_tte', name: 'satima_surat_tte.tanggal_tte', searchable: false, orderable: true },
                    { data: 'nama_penduduk', name: 'nama_penduduk', searchable: true, orderable: true },
                    { data: 'nama_surat', name: 'nama_surat', searchable: true, orderable: true },
                    { data: 'dusun', name: 'satima_surat_tte.dusun', searchable: true, orderable: true },
                    { data: 'nomor_pengantar', name: 'satima_surat_tte.nomor_pengantar', searchable: true, orderable: true },
                    { data: 'tahap', name: 'satima_surat_tte.tahap', class: 'padat', searchable: false, orderable: true },
                ],
                order: [[3, 'desc']]
            });

            $('#dusun, #tahun').on('select2:select change', function() {
                TableData.draw();
            });

            var tunda;
            $('#nomor_pengantar').on('input', function() {
                clearTimeout(tunda);
                tunda = setTimeout(function() { TableData.draw(); }, 400);
            });
        });
    </script>
@endpush
