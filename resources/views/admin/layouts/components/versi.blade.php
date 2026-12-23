{{-- Satima: penanda versi ringkas "OpenSID" + kode commit pendek (tanpa nomor versi). Dipakai di kaki admin, Layanan Mandiri & tema web publik.
     Opsional: $warna (warna teks lencana), $latar (warna latar lencana), $kelas (kelas CSS tautan). --}}
<span class="versi-aplikasi" style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap">
    <a href="https://github.com/OpenSID/OpenSID" target="_blank" rel="noopener" class="{{ $kelas ?? '' }}">OpenSID</a>
    @if ($commit = \App\Satima\Versi\Commit::pendek())
        <span title="Commit terpasang" style="font:500 11px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:{{ $warna ?? '#6b7280' }};background:{{ $latar ?? 'rgba(0,0,0,.05)' }};border:1px solid rgba(0,0,0,.08);border-radius:6px;padding:1px 6px;letter-spacing:.02em">{{ $commit }}</span>
    @endif
</span>
