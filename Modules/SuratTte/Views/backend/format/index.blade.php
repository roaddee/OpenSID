@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Format Surat TTE
        <small>e-Surat Kabupaten</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Format Surat TTE</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    @if (!$aktif)
        <div class="callout callout-warning">
            <p>Alur surat TTE e-Surat kabupaten sedang <b>nonaktif</b>. Semua surat berjalan seperti bawaan OpenSID walaupun formatnya ditandai di bawah. Aktifkan lewat tombol pengaturan (ikon roda gigi) di kanan atas.</p>
        </div>
    @endif

    <div class="box box-info">
        <div class="box-header with-border">
            <div class="row">
                <div class="col-sm-3">
                    <select class="form-control input-sm select2" id="jalur" name="jalur">
                        <option value="">Semua Format Surat</option>
                        <option value="1">Lewat e-Surat Kabupaten</option>
                        <option value="0">Bawaan OpenSID</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="box-body">
            <p class="text-muted">Format yang ditandai memakai nomor surat dari e-Surat kabupaten (bukan register desa), tidak lewat verifikasi sekdes/kades bawaan, dan PDF ber-TTE-nya diarsip di OpenSID.</p>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="tabeldata">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th class="padat">AKSI</th>
                            <th>NAMA SURAT</th>
                            <th>KODE / KLASIFIKASI</th>
                            <th class="padat">LAYANAN MANDIRI</th>
                            <th class="padat">JALUR</th>
                            <th>PERSETUJUAN KADUS</th>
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
                    url: "{{ ci_route('surat_tte_format.datatables') }}",
                    method: 'POST',
                    data: function(req) {
                        req.jalur = $('#jalur').val();
                    }
                },
                columns: [{
                        data: 'DT_RowIndex',
                        class: 'padat',
                        searchable: false,
                        orderable: false
                    },
                    {
                        data: 'aksi',
                        class: 'aksi',
                        searchable: false,
                        orderable: false
                    },
                    {
                        data: 'nama',
                        name: 'nama',
                        searchable: true,
                        orderable: true
                    },
                    {
                        data: 'kode_surat',
                        name: 'kode_surat',
                        searchable: true,
                        orderable: true
                    },
                    {
                        data: 'mandiri',
                        name: 'mandiri',
                        class: 'padat',
                        searchable: false,
                        orderable: true
                    },
                    {
                        data: 'jalur_tte',
                        class: 'padat',
                        searchable: false,
                        orderable: false
                    },
                    {
                        data: 'persetujuan_kadus',
                        searchable: false,
                        orderable: false
                    },
                ],
                order: [
                    [2, 'asc']
                ]
            });

            if (ubah == 0) {
                TableData.column(1).visible(false);
            }

            $('#jalur').on('select2:select change', function() {
                TableData.draw();
            });
        });
    </script>
@endpush
