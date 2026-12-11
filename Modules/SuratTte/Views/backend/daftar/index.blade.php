@include('admin.layouts.components.asset_datatables')
@extends('admin.layouts.index')

@section('title')
    <h1>
        Daftar Surat TTE
        <small>surat bernomor e-Surat kabupaten</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Daftar Surat TTE</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    @if (!$aktif)
        <div class="callout callout-warning">
            <p>Alur surat TTE e-Surat kabupaten sedang <b>nonaktif</b>. Aktifkan lewat tombol pengaturan (roda gigi).</p>
        </div>
    @endif

    <div class="callout callout-info">
        <p>Surat di sini sudah dicetak dengan nomor e-Surat. Unduh PDF-nya <i class="fa fa-download"></i>, lalu unggah ke e-Surat kabupaten untuk ditandatangani (boleh ditandai <i class="fa fa-send"></i> sudah dikirim). Setelah PDF ber-TTE keluar dari e-Surat, pakai <b>Unggah TTE</b> <i class="fa fa-upload"></i>: berkas masuk arsip dan warga bisa mengunduhnya di Layanan Mandiri. Bila ada salah isi sebelum TTE (termasuk salah nomor e-Surat), pakai <b>Batal cetak</b> <i class="fa fa-undo"></i> lalu cetak ulang.</p>
    </div>

    <div class="box box-info">
        <div class="box-header with-border">
            <div class="row">
                <div class="col-sm-3">
                    <select class="form-control input-sm select2" id="tahap" name="tahap">
                        <option value="">Semua Tahap</option>
                        @foreach ($daftarTahap as $nilai => $label)
                            @continue(in_array($nilai, ['menunggu_kadus', 'ditolak_kadus'], true))
                            <option value="{{ $nilai }}" @selected($nilai === 'siap_tte')>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-3">
                    <select class="form-control input-sm select2" id="jalur" name="jalur">
                        <option value="">Semua Jalur</option>
                        <option value="online">Online</option>
                        <option value="offline">Datang ke kantor</option>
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
                            <th>NOMOR E-SURAT</th>
                            <th>PENDUDUK</th>
                            <th>SURAT</th>
                            <th>DUSUN</th>
                            <th>PENGANTAR</th>
                            <th>JALUR</th>
                            <th>DIPERBARUI</th>
                            <th class="padat">TAHAP</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    @if ($bolehUbah)
        <div class="modal fade" id="modal-unggah" tabindex="-1" role="dialog">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    {!! form_open_multipart('', 'id="form-unggah"') !!}
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                        <h4 class="modal-title"><span id="unggah-judul">Unggah PDF ber-TTE</span> <span id="unggah-nomor"></span></h4>
                    </div>
                    <div class="modal-body">
                        <div class="form-group">
                            <label for="berkas">PDF ber-TTE dari e-Surat (maks. {{ $maksMb }} MB)</label>
                            <input type="file" class="form-control input-sm required" id="berkas" name="berkas" accept="application/pdf,.pdf" required>
                        </div>
                        <div class="form-group">
                            <label for="tanggal_tte">Tanggal TTE</label>
                            <input type="date" class="form-control input-sm required" id="tanggal_tte" name="tanggal_tte" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="form-group" id="grup-alasan-ganti" style="display:none">
                            <label for="alasan-ganti">Alasan ganti berkas</label>
                            <textarea class="form-control input-sm" id="alasan-ganti" name="alasan" rows="2" maxlength="500" placeholder="mis. berkas sebelumnya bukan versi final"></textarea>
                        </div>
                        <p class="text-muted small">Berkas diperiksa: harus PDF, nomor e-Surat dicocokkan dengan teks PDF, dan penanda tanda tangan elektronik dicari. Hasil pemeriksaan yang meragukan ditampilkan sebagai catatan.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-social btn-danger btn-sm pull-left" data-dismiss="modal"><i class="fa fa-times"></i> Tutup</button>
                        <button type="submit" class="btn btn-social btn-success btn-sm"><i class="fa fa-upload"></i> Unggah</button>
                    </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modal-tandai" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-sm" role="document">
                <div class="modal-content">
                    {!! form_open('', 'id="form-tandai"') !!}
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                        <h4 class="modal-title">Tandai dikirim</h4>
                    </div>
                    <div class="modal-body">
                        <p>Surat nomor <b id="tandai-nomor"></b> sudah diunggah ke e-Surat kabupaten?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-social btn-danger btn-sm pull-left" data-dismiss="modal"><i class="fa fa-times"></i> Tutup</button>
                        <button type="submit" class="btn btn-social bg-olive btn-sm"><i class="fa fa-send"></i> Ya, sudah</button>
                    </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modal-batal" tabindex="-1" role="dialog">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    {!! form_open('', 'id="form-batal"') !!}
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                        <h4 class="modal-title">Batal cetak <span id="batal-nomor"></span></h4>
                    </div>
                    <div class="modal-body">
                        <p>Arsip surat yang sudah dicetak akan dihapus. Nomor e-Surat bisa dipakai lagi saat cetak ulang.</p>
                        <div class="form-group">
                            <label for="alasan">Alasan</label>
                            <textarea class="form-control input-sm required" id="alasan" name="alasan" rows="3" maxlength="500" required placeholder="mis. nama usaha salah ketik"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-social btn-danger btn-sm pull-left" data-dismiss="modal"><i class="fa fa-times"></i> Tutup</button>
                        <button type="submit" class="btn btn-social bg-maroon btn-sm"><i class="fa fa-undo"></i> Batal cetak</button>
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
            var TableData = $('#tabeldata').DataTable({
                responsive: true,
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ ci_route('surat_tte.datatables') }}",
                    method: 'POST',
                    data: function(req) {
                        req.tahap = $('#tahap').val();
                        req.jalur = $('#jalur').val();
                    }
                },
                columns: [
                    { data: 'DT_RowIndex', class: 'padat', searchable: false, orderable: false },
                    { data: 'aksi', class: 'aksi', searchable: false, orderable: false },
                    { data: 'nomor', name: 'satima_surat_tte.nomor', searchable: true, orderable: true },
                    { data: 'nama_penduduk', name: 'nama_penduduk', searchable: true, orderable: true },
                    { data: 'nama_surat', name: 'nama_surat', searchable: true, orderable: true },
                    { data: 'dusun', name: 'satima_surat_tte.dusun', searchable: true, orderable: true },
                    { data: 'nomor_pengantar', name: 'satima_surat_tte.nomor_pengantar', searchable: true, orderable: true },
                    { data: 'jalur', name: 'satima_surat_tte.jalur', searchable: false, orderable: true },
                    { data: 'updated_at', name: 'satima_surat_tte.updated_at', searchable: false, orderable: true },
                    { data: 'tahap', name: 'satima_surat_tte.tahap', class: 'padat', searchable: false, orderable: true },
                ],
                order: [[8, 'desc']]
            });

            $('#tahap, #jalur').on('select2:select change', function() {
                TableData.draw();
            });

            $('#tabeldata').on('click', '.unggah-tte', function(e) {
                e.preventDefault();
                var ganti = String($(this).data('ganti')) === '1';
                $('#form-unggah').attr('action', $(this).data('href'));
                $('#unggah-judul').text(ganti ? 'Ganti berkas ber-TTE' : 'Unggah PDF ber-TTE');
                $('#unggah-nomor').text($(this).data('nomor') || '');
                $('#berkas').val('');
                $('#alasan-ganti').val('').prop('required', ganti);
                $('#grup-alasan-ganti').toggle(ganti);
                $('#modal-unggah').modal('show');
            });

            $('#tabeldata').on('click', '.tandai-dikirim', function(e) {
                e.preventDefault();
                $('#form-tandai').attr('action', $(this).data('href'));
                $('#tandai-nomor').text($(this).data('nomor') || '');
                $('#modal-tandai').modal('show');
            });

            $('#tabeldata').on('click', '.batal-cetak', function(e) {
                e.preventDefault();
                $('#form-batal').attr('action', $(this).data('href'));
                $('#batal-nomor').text($(this).data('nomor') || '');
                $('#alasan').val('');
                $('#modal-batal').modal('show');
            });
        });
    </script>
@endpush
