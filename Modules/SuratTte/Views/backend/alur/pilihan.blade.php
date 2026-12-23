{{-- Satima: pilihan alur surat desa (sekali), di atas tab Alur Surat. Dimuat admin/pengaturan_surat/partials/pengaturan_alur. --}}
@php
    $alurDesa  = \Modules\SuratTte\Services\AlurDesa::class;
    $kunciAlur = $alurDesa::kunci();
    $alurKini  = $kunciAlur['alur'] ?? $alurDesa::berlaku();
    $ikonAlur  = ['standar' => 'fa-file-text-o', 'kadus' => 'fa-check-square-o'];
    $isiAlur   = [
        'standar' => 'Permohonan online dan surat di kantor langsung diproses admin. Nomor surat dari register desa. Verifikasi sekretaris dan kepala desa mengikuti pengaturan di bawah.',
        'kadus'   => 'Permohonan warga disetujui kepala dusun dulu, lalu dicetak admin dan ditandatangani lewat e-Surat kabupaten. Nomor surat dari e-Surat. Untuk desa di Bali.',
    ];
    $bolehPilih = $kunciAlur === null && is_super_admin() && can('u');
@endphp
<div class="box-body">
    <div class="form-group">
        <label>Alur Surat Desa</label>
        @if ($kunciAlur)
            <div class="callout callout-success" style="margin-bottom: 0">
                <h4><i class="fa fa-lock"></i> {{ $alurDesa::LABEL[$alurKini] }}</h4>
                <p>{{ $isiAlur[$alurKini] }}</p>
                <p><small>Dikunci {{ $kunciAlur['waktu'] ? date('d-m-Y H:i', strtotime($kunciAlur['waktu'])) : '-' }} oleh {{ $kunciAlur['oleh'] ?: '-' }}. Alur tidak bisa diubah lagi.</small></p>
            </div>
        @else
            <div class="satima-alur">
                @foreach ($alurDesa::LABEL as $kode => $label)
                    <button type="button" class="satima-alur-pilihan {{ $kode === $alurKini ? 'aktif' : '' }}" data-alur="{{ $kode }}" @disabled(!$bolehPilih)>
                        <strong><i class="fa {{ $ikonAlur[$kode] }}"></i> {{ $label }}</strong>
                        @if ($kode === $alurKini)
                            <span class="label label-success">Dipakai sekarang</span>
                        @endif
                        <span>{{ $isiAlur[$kode] }}</span>
                    </button>
                @endforeach
            </div>
            <span class="help-block">
                @if ($bolehPilih)
                    Belum dikunci. Klik salah satu untuk mengunci alur desa ini. <b>Pilihan hanya sekali dan tidak bisa diubah.</b>
                @else
                    Belum dikunci. Hanya super admin yang bisa memilih alur surat desa.
                @endif
            </span>
        @endif
    </div>
</div>

@push('css')
    <style>
        .satima-alur { display: flex; flex-wrap: wrap; gap: 12px; }
        .satima-alur-pilihan { flex: 1 1 280px; text-align: left; white-space: normal; background: #fff; color: #333; border: 2px solid #d2d6de; border-radius: 4px; padding: 12px 14px; }
        .satima-alur-pilihan > span:last-child { display: block; margin-top: 6px; color: #555; }
        .satima-alur-pilihan.aktif { border-color: #00a65a; background: #f3fbf7; }
        .satima-alur-pilihan:not([disabled]):hover, .satima-alur-pilihan:not([disabled]):focus { border-color: #3c8dbc; outline: none; }
        .satima-alur-pilihan[disabled] { cursor: not-allowed; }
    </style>
@endpush

@push('scripts')
    @if ($bolehPilih)
        <div class="modal fade" id="satima-modal-alur" tabindex="-1" role="dialog" aria-labelledby="satima-judul-alur">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    {!! form_open(ci_route('surat_tte_alur.pilih')) !!}
                    <input type="hidden" name="alur" value="">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="satima-judul-alur">Kunci alur surat desa</h4>
                    </div>
                    <div class="modal-body">
                        <p>Alur yang dipilih: <b class="satima-nama-alur"></b></p>
                        <p>Pilihan ini hanya bisa dilakukan <b>sekali</b>. Setelah dikunci, alur surat desa tidak bisa diubah dari halaman ini. Perubahan lain di Pengaturan Surat yang belum disimpan tidak ikut tersimpan.</p>
                        <div class="checkbox"><label><input type="checkbox" name="paham" value="1" required> Saya mengerti dan alur ini sudah sesuai untuk desa kami.</label></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-social btn-danger btn-sm pull-left" data-dismiss="modal"><i class="fa fa-times"></i> Batal</button>
                        <button type="submit" class="btn btn-social btn-info btn-sm"><i class="fa fa-lock"></i> Kunci Alur Ini</button>
                    </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
    <script>
        $(function() {
            @if ($bolehPilih)
                $('.satima-alur-pilihan').on('click', function() {
                    var modal = $('#satima-modal-alur');
                    modal.find('[name=alur]').val($(this).data('alur'));
                    modal.find('.satima-nama-alur').text($(this).find('strong').text().trim());
                    modal.find('[name=paham]').prop('checked', false);
                    modal.modal('show');
                });
            @endif
            if (window.location.hash === '#alur') {
                $('a[href="#alur"][data-toggle="tab"]').tab('show');
            }
        });
    </script>
@endpush
