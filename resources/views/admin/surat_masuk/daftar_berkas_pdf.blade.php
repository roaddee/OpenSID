{{-- Satima: laporan Daftar Berkas dan Isi Berkas (html2pdf, A4 mendatar). Satu halaman baru per unit pengolah. --}}
@php
    // Lebar kolom (mm), total 245 mm termasuk ruang sel
    $lebar = [12, 20, 36, 17, 62, 26, 22, 15, 18, 17];
    $kiri  = [2, 4];
@endphp
<style>
    table.kop { width: 100%; border-collapse: collapse; }
    table.kop td { vertical-align: middle; }
    .judul { font-size: 15pt; font-weight: bold; }
    .sub { font-size: 10pt; font-weight: bold; }
    table.data { border-collapse: collapse; }
    table.data th { border: 0.2mm solid #000; background-color: #d9e1f2; font-size: 8.5pt; font-weight: bold; text-align: center; vertical-align: middle; padding: 1mm; }
    table.data td { border: 0.2mm solid #000; font-size: 8.5pt; vertical-align: middle; padding: 1mm; }
    table.data td.nomor { background-color: #ededed; font-size: 7.5pt; font-style: italic; text-align: center; padding: 0.5mm; }
    table.ttd td { font-size: 9pt; text-align: center; }
</style>
@foreach ($kelompok as $unit)
    <page orientation="L" format="A4" backtop="8mm" backbottom="10mm" backleft="6mm" backright="6mm">
        <page_footer>
            <table style="width: 100%;">
                <tr>
                    <td style="width: 50%; font-size: 7.5pt; color: #666;">Daftar Berkas dan Isi Berkas &middot; {{ $unit['unit'] ?: 'Semua' }}</td>
                    <td style="width: 50%; font-size: 7.5pt; color: #666; text-align: right;">Halaman [[page_cu]] dari [[page_nb]]</td>
                </tr>
            </table>
        </page_footer>

        <table class="kop">
            <tr>
                <td style="width: 30mm; text-align: left;">
                    @if ($logo)
                        <img src="{{ $logo }}" style="height: 22mm;">
                    @endif
                </td>
                <td style="width: 217mm; text-align: center;">
                    <span class="judul">DAFTAR BERKAS DAN ISI BERKAS</span><br>
                    <span class="sub">{{ $identitas }}</span>
                    @if ($tahun)
                        <br><span class="sub">TAHUN {{ $tahun }}</span>
                    @endif
                </td>
                <td style="width: 30mm;"></td>
            </tr>
        </table>
        <div style="border-top: 0.6mm solid #000; border-bottom: 0.2mm solid #000; height: 0.8mm; margin-top: 2mm; margin-bottom: 3mm;"></div>
        <table style="margin-bottom: 2mm;">
            <tr>
                <td style="font-size: 10pt; font-weight: bold; width: 28mm;">Unit Pengolah</td>
                <td style="font-size: 10pt;">: {{ \App\Satima\AgendaSuratMasuk\DaftarBerkas::teksUnit($unit['unit']) }}</td>
            </tr>
        </table>

        <table class="data">
            <thead>
                <tr>
                    @foreach ($kolom as $i => $judul)
                        <th style="width: {{ $lebar[$i] - 2 }}mm;">{{ $judul }}</th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($kolom as $i => $judul)
                        <td class="nomor" style="width: {{ $lebar[$i] - 1 }}mm;">{{ $i + 1 }}</td>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($unit['baris'] as $baris)
                    <tr>
                        @foreach ($baris as $i => $nilai)
                            <td style="width: {{ $lebar[$i] - 2 }}mm; text-align: {{ in_array($i, $kiri, true) ? 'left' : 'center' }};">{!! nl2br(e($nilai)) !!}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" style="text-align: center; padding: 3mm;">Tidak ada surat masuk</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if ($ttd || $ketahui)
            <nobreak>
                <br>
                <table class="ttd" style="width: 100%;">
                    <tr>
                        <td style="width: 90mm;">
                            @if ($ketahui)
                                MENGETAHUI<br>{{ strtoupper($ketahui['jabatan']) }}<br><br><br><br><br>
                                <b><u>{{ strtoupper($ketahui['nama']) }}</u></b><br>{{ $ketahui['nip'] }}
                            @endif
                        </td>
                        <td style="width: 97mm;"></td>
                        <td style="width: 90mm;">
                            @if ($ttd)
                                {{ strtoupper($tempat_tanggal) }}<br>{{ strtoupper($ttd['jabatan']) }}<br><br><br><br><br>
                                <b><u>{{ strtoupper($ttd['nama']) }}</u></b><br>{{ $ttd['nip'] }}
                            @endif
                        </td>
                    </tr>
                </table>
            </nobreak>
        @endif
    </page>
@endforeach
