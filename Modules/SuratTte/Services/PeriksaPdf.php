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

use Modules\SuratTte\Exceptions\AlurSuratException;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pemeriksaan berkas PDF ber-TTE yang diunggah admin, tanpa pustaka tambahan.
 *
 * Penolakan (galat): bukan PDF (MIME + header %PDF-), kosong, atau melebihi batas ukuran.
 * Peringatan saja (tidak menolak): tidak ada penanda tanda tangan (/ByteRange), nomor e-Surat tidak ditemukan
 * di teks PDF, atau isi awal berkas tidak sama dengan PDF cetakan OpenSID.
 */
class PeriksaPdf
{
    /**
     * @return array{peringatan: list<string>, tautan: string|null, hash: string, sama_dengan_asli: bool|null}
     */
    public function periksa(string $berkas, ?string $nomor, ?string $berkasAsli, int $maksMb): array
    {
        if (! is_file($berkas) || ($ukuran = (int) filesize($berkas)) === 0) {
            throw new AlurSuratException('Berkas PDF ber-TTE wajib diunggah.');
        }

        $maksMb = max(1, $maksMb);
        if ($ukuran > $maksMb * 1024 * 1024) {
            throw new AlurSuratException("Ukuran berkas melebihi batas {$maksMb} MB.");
        }

        $isi  = (string) file_get_contents($berkas);
        $mime = function_exists('finfo_open') ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($berkas) : 'application/pdf';
        if (! str_starts_with(ltrim(substr($isi, 0, 1024)), '%PDF-') || ! in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
            throw new AlurSuratException('Berkas yang diunggah bukan PDF.');
        }

        $peringatan = [];

        if (! str_contains($isi, '/ByteRange')) {
            $peringatan[] = 'Tidak ditemukan penanda tanda tangan elektronik (/ByteRange) di PDF. Pastikan yang diunggah adalah PDF hasil TTE dari e-Surat.';
        }

        $nomor = trim((string) $nomor);
        if ($nomor !== '' && ! $this->memuatTeks($isi, $nomor)) {
            $peringatan[] = "Nomor e-Surat {$nomor} tidak terbaca di teks PDF. Periksa sekali lagi bahwa berkas ini memang surat bernomor tersebut.";
        }

        $samaDenganAsli = null;
        if ($berkasAsli !== null && is_file($berkasAsli) && ($ukuranAsli = (int) filesize($berkasAsli)) > 0) {
            // TTE PAdES menambahkan bagian baru di belakang berkas asli; bila e-Surat tidak menyusun ulang PDF,
            // bagian awal berkas ber-TTE sama persis dengan PDF cetakan OpenSID.
            $samaDenganAsli = $ukuranAsli <= $ukuran && hash_equals(hash_file('sha256', $berkasAsli), hash('sha256', substr($isi, 0, $ukuranAsli)));
        }

        return [
            'peringatan'       => $peringatan,
            'tautan'           => $this->tautanVerifikasi($isi),
            'hash'             => hash('sha256', $isi),
            'sama_dengan_asli' => $samaDenganAsli,
        ];
    }

    /**
     * Cari teks di isi PDF mentah dan di setiap stream yang dimampatkan (FlateDecode).
     */
    private function memuatTeks(string $isi, string $teks): bool
    {
        $varian = array_unique([$teks, str_replace('/', '\\/', $teks)]);

        foreach ($varian as $cari) {
            if (str_contains($isi, $cari)) {
                return true;
            }
        }

        if (! preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $isi, $cocok)) {
            return false;
        }

        foreach ($cocok[1] as $stream) {
            $teksStream = @gzuncompress($stream);
            if ($teksStream === false) {
                continue;
            }

            // Teks PDF bisa terpecah per potongan "(...)": gabungkan isi literal string untuk pencarian kedua.
            $gabung = preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/s', $teksStream, $bagian)
                ? implode('', array_map(static fn (string $b): string => stripslashes(substr($b, 1, -1)), $bagian[0]))
                : '';

            foreach ($varian as $cari) {
                if (str_contains($teksStream, $cari) || str_contains($gabung, $teks)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Tautan verifikasi dari anotasi tautan PDF (/URI), bila ada; hanya yang mengandung kata verif/tte/bsre/e-surat.
     */
    private function tautanVerifikasi(string $isi): ?string
    {
        if (! preg_match_all('#/URI\s*\((https?://[^)\s]{4,250})\)#', $isi, $cocok)) {
            return null;
        }

        foreach (array_unique($cocok[1]) as $url) {
            if (preg_match('/verif|tte|bsre|esurat|e-surat/i', $url)) {
                return $url;
            }
        }

        // Tautan lain (mis. situs pembuat PDF) bukan tautan verifikasi.
        return null;
    }
}
