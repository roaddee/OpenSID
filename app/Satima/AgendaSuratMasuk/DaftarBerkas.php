<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

namespace App\Satima\AgendaSuratMasuk;

use App\Models\DisposisiSuratmasuk;
use App\Models\RefJabatan;
use App\Models\SuratMasuk;
use Illuminate\Support\Collection;

/**
 * Laporan "Daftar Berkas dan Isi Berkas" dari Buku Agenda Surat Masuk.
 *
 * Unit Pengolah = jabatan perangkat yang dituju pada Disposisi Kepada. Surat yang didisposisikan ke beberapa
 * jabatan muncul di daftar setiap jabatan tersebut. Daftar diurutkan berdasarkan kode klasifikasi.
 */
class DaftarBerkas
{
    public const BELUM_DISPOSISI = 'Belum Didisposisi';

    /**
     * Judul kolom laporan, urut sesuai format.
     */
    public const KOLOM = [
        'No. Berkas',
        'Kode Klasifikasi',
        'Uraian Berkas (Isi Singkat/Perihal)',
        'Nomor Item Arsip',
        'Uraian Informasi Arsip',
        'Kurun Waktu (Tanggal Surat)',
        'Tingkat Perkembangan',
        'Jumlah',
        'Kategori Arsip',
        'Ket.',
    ];

    /**
     * Kelompokkan surat masuk per unit pengolah.
     *
     * @param list<int|string> $idSurat
     * @param int|string|null  $unit    id ref_jabatan untuk satu unit saja; kosong = semua unit
     *
     * @return list<array{unit: string, baris: list<list<string>>}>
     */
    public function kelompok(array $idSurat, $unit = null): array
    {
        $surat = $idSurat === []
            ? collect()
            : SuratMasuk::whereIn('id', $idSurat)->get()->keyBy('id');

        $disposisi = $surat->isEmpty()
            ? collect()
            : DisposisiSuratmasuk::whereIn('id_surat_masuk', $surat->keys()->all())->get(['id_surat_masuk', 'disposisi_ke']);

        $jabatan = RefJabatan::urut()->pluck('nama', 'id');

        // id surat per jabatan
        $perUnit = [];

        foreach ($disposisi as $item) {
            if ($jabatan->has($item->disposisi_ke)) {
                $perUnit[(string) $item->disposisi_ke][] = $item->id_surat_masuk;
            }
        }
        $sudahDisposisi = collect($perUnit)->flatten()->unique()->all();
        $tanpaDisposisi = $surat->keys()->diff($sudahDisposisi)->values()->all();

        $hasil = [];

        if ($unit !== null && $unit !== '') {
            $hasil[] = $this->unit($this->namaUnit($jabatan->get($unit, '')), $surat->only($perUnit[(string) $unit] ?? []));

            return $hasil;
        }

        foreach ($jabatan as $id => $nama) {
            if (! empty($perUnit[(string) $id])) {
                $hasil[] = $this->unit($this->namaUnit($nama), $surat->only($perUnit[(string) $id]));
            }
        }

        if ($tanpaDisposisi !== []) {
            $hasil[] = $this->unit(self::BELUM_DISPOSISI, $surat->only($tanpaDisposisi));
        }

        if ($hasil === []) {
            $hasil[] = ['unit' => '', 'baris' => []];
        }

        return $hasil;
    }

    /**
     * Teks "Unit Pengolah : Desa X ( Jabatan )".
     */
    public static function teksUnit(string $unit): string
    {
        $desa = ucwords(setting('sebutan_desa') ?: 'desa') . ' ' . identitas('nama_desa');

        return $unit === '' ? $desa : "{$desa} ( {$unit} )";
    }

    /**
     * Baris identitas di bawah judul.
     */
    public static function identitasDesa(): string
    {
        return strtoupper(
            'Pemerintah ' . (setting('sebutan_desa') ?: 'desa') . ' ' . identitas('nama_desa')
            . ' ' . (setting('sebutan_kecamatan') ?: 'kecamatan') . ' ' . identitas('nama_kecamatan')
            . ' ' . (setting('sebutan_kabupaten') ?: 'kabupaten') . ' ' . identitas('nama_kabupaten')
        );
    }

    /**
     * Berkas logo desa di disk (bawaan OpenSID bila desa belum mengunggah logo).
     */
    public static function berkasLogo(): ?string
    {
        $calon = [
            gambar_desa(identitas('logo'), false, true),
            // Logo bawaan OpenSID kini di public/ (gambar_desa masih menunjuk ke root proyek)
            public_path('assets/files/logo/opensid_logo.png'),
        ];

        foreach ($calon as $berkas) {
            if ($berkas && is_file($berkas) && @getimagesize($berkas)) {
                return $berkas;
            }
        }

        return null;
    }

    /**
     * Logo untuk PDF: PNG/JPG apa adanya, format lain (webp/gif) diubah ke PNG sementara.
     */
    public static function logoPdf(?string $berkas): ?string
    {
        if (! $berkas || ! ($info = @getimagesize($berkas))) {
            return null;
        }

        if (in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return $berkas;
        }

        $gambar = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($berkas)) : false;
        if (! $gambar) {
            return null;
        }

        $sementara = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'logo_desa_' . md5($berkas) . '.png';
        imagesavealpha($gambar, true);
        imagepng($gambar, $sementara);

        return $sementara;
    }

    private function namaUnit(string $nama): string
    {
        return ucwords(strtolower(trim($nama)));
    }

    /**
     * @param Collection<int, SuratMasuk> $surat
     */
    private function unit(string $nama, Collection $surat): array
    {
        $baris = $surat
            ->sortBy([
                static fn ($a, $b) => strnatcasecmp((string) $a->kode_surat, (string) $b->kode_surat),
                static fn ($a, $b) => strcmp((string) $a->tanggal_surat, (string) $b->tanggal_surat),
                static fn ($a, $b) => (int) $a->nomor_urut <=> (int) $b->nomor_urut,
            ])
            ->values()
            ->map(static fn (SuratMasuk $item, int $i): array => [
                str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                (string) $item->kode_surat,
                (string) $item->isi_singkat,
                (string) $item->nomor_item_arsip,
                (string) ($item->uraian_informasi_arsip ?: self::uraianBawaan($item)),
                $item->tanggal_surat ? tgl_indo($item->tanggal_surat) : '',
                (string) $item->tingkat_perkembangan,
                $item->jumlah_lembar !== null && $item->jumlah_lembar !== '' ? $item->jumlah_lembar . ' lembar' : '',
                (string) $item->kategori_arsip,
                (string) $item->keterangan_arsip,
            ])
            ->all();

        return ['unit' => $nama, 'baris' => $baris];
    }

    /**
     * Surat lama yang belum punya uraian informasi arsip: susun dari pengirim, nomor dan perihal.
     */
    private static function uraianBawaan(SuratMasuk $item): string
    {
        $teks = trim('Surat dari ' . $item->pengirim . ($item->nomor_surat ? ' Nomor: ' . $item->nomor_surat : ''));

        return $item->isi_singkat ? "{$teks} tentang {$item->isi_singkat}" : $teks;
    }
}
