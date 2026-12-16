<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

namespace App\Satima\BukuAdministrasi;

use App\Models\DokumenHidup;
use App\Models\Ekspedisi;
use App\Models\Pamong;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\TanahDesa;
use App\Models\TanahKasDesa;
use Throwable;

/**
 * Kartu menu Buku Administrasi Umum (pengganti menu kiri): judul, tautan, ikon, warna, dan jumlah data.
 */
class KartuBuku
{
    /**
     * @return list<array{nav: string, judul: string, url: string, ikon: string, warna: string, jumlah: int|null}>
     */
    public static function daftar(): array
    {
        $jumlah = cache()->remember('satima_kartu_buku_umum_' . identitas('id'), 60, static fn (): array => [
            'peraturan'     => self::hitung(static fn () => DokumenHidup::peraturanDesa(3)->count()),
            'keputusan'     => self::hitung(static fn () => DokumenHidup::peraturanDesa(2)->count()),
            'pengurus'      => self::hitung(static fn () => Pamong::where('pamong_status', 1)->count()),
            'tanah_kas'     => self::hitung(static fn () => TanahKasDesa::visible()->count()),
            'tanah'         => self::hitung(static fn () => TanahDesa::visible()->count()),
            'agenda_keluar' => self::hitung(static fn () => SuratKeluar::count()),
            'agenda_masuk'  => self::hitung(static fn () => SuratMasuk::count()),
            'ekspedisi'     => self::hitung(static fn () => Ekspedisi::count()),
            'lembaran'      => self::hitung(static fn () => DokumenHidup::peraturanDesa(3)->count()),
        ]);

        $kartu = [
            ['peraturan', SebutanDesa('Buku Peraturan di [Desa]'), 'dokumen_sekretariat/peraturan', 'fa-gavel', 'biru'],
            ['keputusan', 'Buku Keputusan ' . ucwords(setting('sebutan_kepala_desa')), 'dokumen_sekretariat/keputusan', 'fa-legal', 'biru'],
            ['inventaris', SebutanDesa('Buku Inventaris dan Kekayaan [Desa]'), 'bumindes_inventaris_kekayaan', 'fa-cubes', 'jingga'],
            ['pengurus', 'Buku ' . ucwords(setting('sebutan_pemerintah_desa')), 'pengurus', 'fa-users', 'tosca'],
            ['tanah_kas', SebutanDesa('Buku Tanah Kas [Desa]'), 'bumindes_tanah_kas_desa/clear', 'fa-map', 'hijau'],
            ['tanah', SebutanDesa('Buku Tanah di [Desa]'), 'bumindes_tanah_desa', 'fa-map-o', 'hijau'],
            ['agenda_keluar', 'Buku Agenda - Surat Keluar', 'surat_keluar', 'fa-paper-plane', 'merah'],
            ['agenda_masuk', 'Buku Agenda - Surat Masuk', 'surat_masuk', 'fa-inbox', 'merah'],
            ['ekspedisi', 'Buku Ekspedisi', 'ekspedisi/clear', 'fa-truck', 'ungu'],
            ['lembaran', SebutanDesa('Buku Lembaran [Desa] dan Berita [Desa]'), 'lembaran_desa', 'fa-newspaper-o', 'abu'],
        ];

        return array_map(static fn (array $k): array => [
            'nav'    => $k[0],
            'judul'  => $k[1],
            'url'    => site_url($k[2]),
            'ikon'   => $k[3],
            'warna'  => $k[4],
            'jumlah' => $jumlah[$k[0]] ?? null,
        ], $kartu);
    }

    private static function hitung(callable $hitung): ?int
    {
        try {
            return (int) $hitung();
        } catch (Throwable $e) {
            log_message('error', 'Satima kartu buku: ' . $e->getMessage());

            return null;
        }
    }
}
