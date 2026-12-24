@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Perangkat API
        <small>aplikasi Android Pintu Desa</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Perangkat API</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="callout callout-info">
        <p>Alamat API untuk aplikasi: <code>{{ $alamatApi }}</code>. Setiap perangkat yang masuk (warga dengan NIK + PIN Layanan Mandiri, perangkat desa dengan akun OpenSID) mendapat satu token yang berlaku 180 hari. Cabut token bila ponsel hilang atau berganti pemegang.</p>
    </div>

    <div class="box box-info">
        <div class="box-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="tabeldata">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th class="padat">AKSI</th>
                            <th>PEMILIK</th>
                            <th>JENIS</th>
                            <th>PERANGKAT</th>
                            <th>TERAKHIR DIPAKAI</th>
                            <th>BERLAKU SAMPAI</th>
                            <th>DIBUAT</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    @if ($bolehUbah)
        <div class="modal fade" id="modal-cabut" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-sm" role="document">
                <div class="modal-content">
                    {!! form_open('', 'id="form-cabut"') !!}
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                        <h4 class="modal-title">Cabut token</h4>
                    </div>
                    <div class="modal-body">
                        <p>Cabut token perangkat <b id="cabut-nama"></b>? Aplikasi di perangkat itu akan keluar.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-social btn-danger btn-sm pull-left" data-dismiss="modal"><i class="fa fa-times"></i> Tutup</button>
                        <button type="submit" class="btn btn-social bg-maroon btn-sm"><i class="fa fa-ban"></i> Cabut</button>
                    </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            $('#tabeldata').DataTable({
                responsive: true,
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ ci_route('surat_tte_api.datatables') }}",
                    method: 'POST'
                },
                columns: [
                    { data: 'DT_RowIndex', class: 'padat', searchable: false, orderable: false },
                    { data: 'aksi', class: 'aksi', searchable: false, orderable: false },
                    { data: 'pemilik', name: 'pemilik', searchable: true, orderable: false },
                    { data: 'tokenable_type', name: 't.tokenable_type', searchable: false, orderable: true },
                    { data: 'name', name: 't.name', searchable: true, orderable: true },
                    { data: 'last_used_at', name: 't.last_used_at', searchable: false, orderable: true },
                    { data: 'expires_at', name: 't.expires_at', searchable: false, orderable: true },
                    { data: 'created_at', name: 't.created_at', searchable: false, orderable: true },
                ],
                order: [[7, 'desc']]
            });

            $('#tabeldata').on('click', '.cabut-token', function(e) {
                e.preventDefault();
                $('#form-cabut').attr('action', $(this).data('href'));
                $('#cabut-nama').text($(this).data('nama') || '');
                $('#modal-cabut').modal('show');
            });
        });
    </script>
@endpush
