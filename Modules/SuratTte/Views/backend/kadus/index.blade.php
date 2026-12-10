@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Antrean Kepala Dusun
        <small>{{ $dusun === null ? 'semua dusun' : 'dusun ' . $dusun->implode(', ') }}</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Antrean Kepala Dusun</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    @if (!$aktif)
        <div class="callout callout-warning">
            <p>Alur surat TTE e-Surat kabupaten sedang <b>nonaktif</b>. Permohonan baru tidak masuk antrean ini sampai diaktifkan lewat tombol pengaturan (roda gigi).</p>
        </div>
    @endif

    @if ($dusun !== null && $dusun->isEmpty())
        <div class="callout callout-danger">
            <p>Akun Anda dibatasi wilayah tetapi belum punya dusun. Minta admin mengatur <b>Akses Wilayah</b> akun Anda di Pengaturan → Pengguna.</p>
        </div>
    @endif

    @if (!empty($tanpaKadus))
        <div class="callout callout-warning">
            <p><b>Permohonan menunggu di dusun tanpa akun kepala dusun:</b>
                @foreach ($tanpaKadus as $namaDusun => $jumlah)
                    {{ $namaDusun }} ({{ $jumlah }}){{ $loop->last ? '' : ',' }}
                @endforeach
            </p>
            <p>Buat akun kadus (grup Kepala Dusun, wilayah dibatasi ke dusunnya) atau putuskan atas nama kadus dari halaman Periksa. Putusan atas nama kadus tercatat di riwayat.</p>
        </div>
    @endif

    <div class="box box-info">
        <div class="box-header with-border">
            <div class="row">
                <div class="col-sm-3">
                    <select class="form-control input-sm select2" id="tahap" name="tahap">
                        <option value="">Semua Tahap</option>
                        @foreach ($daftarTahap as $nilai => $label)
                            <option value="{{ $nilai }}" @selected($nilai === 'menunggu_kadus')>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="box-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="tabeldata">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th class="padat">AKSI</th>
                            <th>TANGGAL AJUAN</th>
                            <th>PEMOHON</th>
                            <th>NIK</th>
                            <th>SURAT</th>
                            <th>DUSUN</th>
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
                    url: "{{ ci_route('surat_tte_kadus.datatables') }}",
                    method: 'POST',
                    data: function(req) {
                        req.tahap = $('#tahap').val();
                    }
                },
                columns: [
                    { data: 'DT_RowIndex', class: 'padat', searchable: false, orderable: false },
                    { data: 'aksi', class: 'aksi', searchable: false, orderable: false },
                    { data: 'created_at', name: 'satima_surat_tte.created_at', searchable: false, orderable: true },
                    { data: 'nama_pemohon', name: 'nama_pemohon', searchable: true, orderable: true },
                    { data: 'nik_pemohon', name: 'nik_pemohon', searchable: true, orderable: false },
                    { data: 'nama_surat', name: 'nama_surat', searchable: true, orderable: true },
                    { data: 'dusun', name: 'satima_surat_tte.dusun', searchable: true, orderable: true },
                    { data: 'tahap', name: 'satima_surat_tte.tahap', class: 'padat', searchable: false, orderable: true },
                ],
                order: [[2, 'asc']]
            });

            $('#tahap').on('select2:select change', function() {
                TableData.draw();
            });
        });
    </script>
@endpush
