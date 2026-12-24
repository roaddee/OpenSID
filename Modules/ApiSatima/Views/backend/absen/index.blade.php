@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Absen Aplikasi
        <small>bukti absen perangkat desa lewat aplikasi Android</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Absen Aplikasi</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="callout callout-info">
        <p>Setiap absen masuk/keluar lewat aplikasi dicatat dengan lokasi GPS dan jaraknya ke kantor desa (radius yang diizinkan {{ $radius }} m, setelan Jarak Kehadiran).
            Selfie dengan cek keaktifan wajah saat ini <b>{{ $wajibSelfie ? 'wajib' : 'tidak wajib' }}</b> (setelan Wajib Selfie Absen Aplikasi di Pengaturan Kehadiran).
            Rekap kehadiran tetap di menu Kehadiran.</p>
    </div>

    <div class="box box-info">
        <div class="box-header with-border">
            <div class="form-inline">
                <label for="tanggal">Tanggal</label>
                <input type="date" id="tanggal" class="form-control input-sm" value="{{ $tanggal }}">
                <button type="button" id="semua" class="btn btn-default btn-sm">Semua tanggal</button>
            </div>
        </div>
        <div class="box-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="tabeldata">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th>WAKTU</th>
                            <th>PERANGKAT</th>
                            <th>ABSEN</th>
                            <th>JARAK KE KANTOR</th>
                            <th>CEK KEAKTIFAN</th>
                            <th>SELFIE</th>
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
            var tabel = $('#tabeldata').DataTable({
                responsive: true,
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ ci_route('surat_tte_absen.datatables') }}",
                    method: 'POST',
                    data: function(d) {
                        d.tanggal = $('#tanggal').val();
                    }
                },
                columns: [
                    { data: 'DT_RowIndex', class: 'padat', searchable: false, orderable: false },
                    { data: 'created_at', name: 'l.created_at', searchable: false, orderable: true },
                    { data: 'nama', name: 'nama', searchable: true, orderable: false },
                    { data: 'jenis', name: 'l.jenis', searchable: false, orderable: true },
                    { data: 'lokasi', name: 'l.jarak', searchable: false, orderable: true },
                    { data: 'keaktifan', name: 'l.keaktifan_lolos', searchable: false, orderable: true },
                    { data: 'foto', name: 'l.foto', searchable: false, orderable: false },
                ],
                order: [[1, 'desc']]
            });

            $('#tanggal').on('change', function() { tabel.ajax.reload(); });
            $('#semua').on('click', function() { $('#tanggal').val(''); tabel.ajax.reload(); });
        });
    </script>
@endpush
