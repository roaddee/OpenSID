{{-- Satima: pengingat super admin di Pengaturan Surat selama alur surat desa belum dikunci. --}}
@if (is_super_admin() && \Modules\SuratTte\Services\AlurDesa::kunci() === null)
    <div class="callout callout-info">
        <p>Alur surat desa belum dikunci. Saat ini dipakai: <b>{{ \Modules\SuratTte\Services\AlurDesa::LABEL[\Modules\SuratTte\Services\AlurDesa::berlaku()] }}</b>. <a href="{{ ci_route('surat_master.pengaturan') }}#alur">Pilih dan kunci alur surat</a></p>
    </div>
@endif
