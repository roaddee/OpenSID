{{-- Satima: menu Buku Administrasi Umum berupa kartu di atas isi (isi memakai lebar penuh) --}}
@php($kartuBuku = \App\Satima\BukuAdministrasi\KartuBuku::daftar())
<style>
    .kartu-buku { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin: 0 0 15px; }
    .kartu-buku a { display: flex; align-items: center; gap: 12px; min-height: 62px; padding: 10px 14px; border-radius: 14px; color: #fff; font-weight: 600; font-size: 14px; line-height: 1.25; text-decoration: none; box-shadow: 0 4px 10px rgba(0, 0, 0, .12); transition: transform .15s, box-shadow .15s; }
    .kartu-buku a:hover, .kartu-buku a:focus { transform: translateY(-2px); box-shadow: 0 8px 16px rgba(0, 0, 0, .18); color: #fff; }
    .kartu-buku a .ikon { flex: 0 0 36px; height: 36px; border-radius: 10px; background: rgba(255, 255, 255, .22); display: flex; align-items: center; justify-content: center; font-size: 17px; }
    .kartu-buku a .jml { margin-left: auto; background: #fff; color: #333; border-radius: 8px; padding: 1px 8px; font-size: 12px; font-weight: 700; }
    .kartu-buku a.aktif { outline: 3px solid #1d3f8f; outline-offset: 2px; }
    .kartu-buku .biru { background: linear-gradient(135deg, #2f6fd6, #1d4fa8); }
    .kartu-buku .merah { background: linear-gradient(135deg, #d9617f, #b94a6b); }
    .kartu-buku .jingga { background: linear-gradient(135deg, #e88a63, #cf6a4a); }
    .kartu-buku .tosca { background: linear-gradient(135deg, #4fb6c9, #3796ad); }
    .kartu-buku .ungu { background: linear-gradient(135deg, #8a7fd1, #6a5fb8); }
    .kartu-buku .hijau { background: linear-gradient(135deg, #5fb98a, #3f9a6c); }
    .kartu-buku .abu { background: linear-gradient(135deg, #9aa3ad, #7d8792); }
    @media (max-width: 1200px) { .kartu-buku { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 768px) { .kartu-buku { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 480px) { .kartu-buku { grid-template-columns: minmax(0, 1fr); } }
</style>
<nav class="kartu-buku" aria-label="Buku Administrasi Umum">
    @foreach ($kartuBuku as $kartu)
        <a href="{{ $kartu['url'] }}" class="{{ $kartu['warna'] }} @if (($selected_nav ?? '') == $kartu['nav']) aktif @endif" @if (($selected_nav ?? '') == $kartu['nav']) aria-current="page" @endif>
            <span class="ikon"><i class="fa {{ $kartu['ikon'] }}"></i></span>
            <span>{{ $kartu['judul'] }}</span>
            @if ($kartu['jumlah'] !== null)
                <span class="jml" title="Jumlah data">{{ $kartu['jumlah'] }}</span>
            @endif
        </a>
    @endforeach
</nav>
