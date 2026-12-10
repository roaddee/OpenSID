@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Register Pengantar Kadus
        <small>{{ $dusun === null ? 'semua dusun' : 'dusun ' . $dusun->implode(', ') }}</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Register Pengantar Kadus</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="box box-info">
        <div class="box-header with-border">
            <div class="row">
                <div class="col-sm-3">
                    <select class="form-control input-sm select2" id="dusun" name="dusun">
                        <option value="">Semua Dusun</option>
                        @foreach ($daftarDusun as $item)
                            <option value="{{ $item }}">{{ $item }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-2">
                    <select class="form-control input-sm select2" id="tahun" name="tahun">
                        <option value="">Semua Tahun</option>
                        @foreach ($daftarTahun as $item)
                            <option value="{{ $item }}" @selected($loop->first)>{{ $item }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="box-body">
            <p class="text-muted">Nomor surat pengantar kepala dusun untuk surat jalur e-Surat kabupaten. Nomor yang sama di satu dusun dan satu tahun ditandai <span class="label label-danger">ganda</span>.</p>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="tabeldata">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th>TANGGAL PENGANTAR</th>
                            <th>NOMOR PENGANTAR</th>
                            <th>DUSUN</th>
                            <th>PEMOHON</th>
                            <th>SURAT</th>
                            <th>JALUR</th>
                            <th>DIISI</th>
                            <th>TAHAP</th>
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
                    url: "{{ ci_route('surat_tte_pengantar.datatables') }}",
                    method: 'POST',
                    data: function(req) {
                        req.dusun = $('#dusun').val();
                        req.tahun = $('#tahun').val();
                    }
                },
                columns: [
                    { data: 'DT_RowIndex', class: 'padat', searchable: false, orderable: false },
                    { data: 'tanggal_pengantar', name: 'satima_surat_tte.tanggal_pengantar', searchable: false, orderable: true },
                    { data: 'nomor_pengantar', name: 'satima_surat_tte.nomor_pengantar', searchable: true, orderable: true },
                    { data: 'dusun', name: 'satima_surat_tte.dusun', searchable: true, orderable: true },
                    { data: 'nama_pemohon', name: 'nama_pemohon', searchable: true, orderable: true },
                    { data: 'nama_surat', name: 'nama_surat', searchable: true, orderable: true },
                    { data: 'jalur', name: 'satima_surat_tte.jalur', searchable: false, orderable: true },
                    { data: 'pengantar_diisi', name: 'satima_surat_tte.pengantar_diisi', searchable: false, orderable: false },
                    { data: 'tahap', name: 'satima_surat_tte.tahap', searchable: false, orderable: true },
                ],
                order: [[1, 'desc']]
            });

            $('#dusun, #tahun').on('select2:select change', function() {
                TableData.draw();
            });
        });
    </script>
@endpush
