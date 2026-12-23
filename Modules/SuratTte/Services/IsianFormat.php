<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul Surat TTE: alur surat ber-TTE lewat e-Surat kabupaten (pilot Desa Kekeran).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\SuratTte\Services;

use App\Models\FormatSurat;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Kode isian yang dipasang modul ke format surat (tanpa mengubah inti): Dusun Lokasi Usaha (SKU), Nomor Pengantar
 * dan Tanggal Pengantar (semua format jalur e-Surat). Isian hanya ditambahkan bila belum ada.
 */
class IsianFormat
{
    public const KODE_DUSUN_USAHA       = '[form_dusun_lokasi_usaha]';
    public const KODE_NOMOR_PENGANTAR   = '[form_nomor_pengantar]';
    public const KODE_TANGGAL_PENGANTAR = '[form_tanggal_pengantar]';

    /**
     * Isian yang hanya diisi kadus/admin, tidak ditampilkan di form Layanan Mandiri.
     */
    public const KODE_TANPA_WARGA = [self::KODE_NOMOR_PENGANTAR, self::KODE_TANGGAL_PENGANTAR];

    /**
     * @return array<string, mixed>
     */
    public static function isianDusunUsaha(): array
    {
        return self::isian('select-otomatis', self::KODE_DUSUN_USAHA, 'Dusun Lokasi Usaha', 'Pilih Dusun Lokasi Usaha', 'tweb_wil_clusterdesa');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function isianPengantar(): array
    {
        return [
            self::isian('text', self::KODE_NOMOR_PENGANTAR, 'Nomor Pengantar', 'Nomor surat pengantar kepala dusun'),
            self::isian('date', self::KODE_TANGGAL_PENGANTAR, 'Tanggal Pengantar', 'Tanggal surat pengantar kepala dusun'),
        ];
    }

    /**
     * Tambahkan isian yang belum ada ke format surat. Mengembalikan jumlah isian yang ditambahkan.
     *
     * @param list<array<string, mixed>> $daftar
     */
    public static function pastikan(int $formatSuratId, array $daftar): int
    {
        $format = FormatSurat::withoutGlobalScopes()->where('id', $formatSuratId)->first();
        if (! $format) {
            return 0;
        }

        $kodeIsian = json_decode((string) $format->getRawOriginal('kode_isian'), true);
        $kodeIsian = is_array($kodeIsian) ? $kodeIsian : [];
        $ada       = array_map(static fn ($isian) => strtolower((string) ($isian['kode'] ?? '')), $kodeIsian);
        $tambah    = 0;

        foreach ($daftar as $isian) {
            if (! in_array(strtolower((string) $isian['kode']), $ada, true)) {
                $kodeIsian[] = $isian;
                $tambah++;
            }
        }

        if ($tambah > 0) {
            FormatSurat::withoutGlobalScopes()->where('id', $format->id)->update(['kode_isian' => json_encode($kodeIsian)]);
            cache()->flush();
        }

        return $tambah;
    }

    /**
     * Lepaskan isian bawaan modul dari semua format surat desa (alur standar). Isian yang kodenya masih dipakai di
     * template surat dibiarkan supaya kode itu tidak tercetak mentah.
     *
     * @param list<string> $daftarKode
     */
    public static function lepaskan(array $daftarKode): int
    {
        $jumlah = 0;

        FormatSurat::withoutGlobalScopes()->where('config_id', identitas('id'))
            ->where(static function ($query) use ($daftarKode): void {
                foreach ($daftarKode as $kode) {
                    $query->orWhere('kode_isian', 'like', '%' . $kode . '%');
                }
            })
            ->get(['id', 'kode_isian', 'template', 'template_desa'])
            ->each(static function (FormatSurat $format) use ($daftarKode, &$jumlah): void {
                $isian = json_decode((string) $format->getRawOriginal('kode_isian'), true);
                if (! is_array($isian)) {
                    return;
                }

                $template = strtolower($format->getRawOriginal('template') . $format->getRawOriginal('template_desa'));
                $sisa     = array_values(array_filter($isian, static function ($item) use ($daftarKode, $template): bool {
                    $kode = strtolower((string) ($item['kode'] ?? ''));

                    return ! in_array($kode, $daftarKode, true) || str_contains($template, $kode);
                }));

                if (count($sisa) !== count($isian)) {
                    FormatSurat::withoutGlobalScopes()->where('id', $format->id)->update(['kode_isian' => json_encode($sisa)]);
                    $jumlah++;
                }
            });

        return $jumlah;
    }

    /**
     * Nilai isian dari data form: admin mengirim nama kolom dari kode ("nomor_pengantar"), Layanan Mandiri dari
     * nama isian (underscore). Keduanya dicoba.
     *
     * @param array<string, mixed> $data
     */
    public static function nilai(array $data, string $kode, ?string $nama = null): ?string
    {
        $kunci = [str_replace(['[form_', ']'], '', strtolower($kode))];
        if ($nama) {
            $kunci[] = self::kunci($nama);
        }

        foreach ($kunci as $item) {
            $nilai = $data[$item] ?? null;
            if (is_scalar($nilai) && trim((string) $nilai) !== '') {
                return trim((string) $nilai);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function isian(string $tipe, string $kode, string $nama, string $deskripsi, ?string $refrensi = null): array
    {
        return [
            'tipe'         => $tipe,
            'kode'         => $kode,
            'nama'         => $nama,
            'deskripsi'    => $deskripsi,
            'atribut'      => '',
            'required'     => '1',
            'pilihan'      => null,
            'refrensi'     => $refrensi,
            'kolom'        => '',
            'label'        => '',
            'kaitkan_kode' => '',
        ];
    }

    /**
     * Kunci isian di isian_form permohonan (sama dengan underscore($nama, true, true) inti), tanpa helper
     * CodeIgniter supaya bisa dipakai juga dari API Laravel.
     */
    public static function kunci(string $nama): string
    {
        return str_replace(' ', '_', mb_strtolower(trim($nama)));
    }
}
