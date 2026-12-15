<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

namespace App\Satima\AgendaSuratMasuk;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use ZipArchive;

/**
 * Berkas Excel (.xlsx) "Daftar Berkas dan Isi Berkas": satu lembar kerja per unit pengolah, logo desa di kiri atas.
 *
 * OpenSpout tidak bisa menyisipkan gambar, jadi logo ditambahkan langsung ke paket xlsx setelah ditulis.
 */
class UnduhExcel
{
    /**
     * Lebar kolom A..J (satuan lebar karakter Excel).
     */
    private const LEBAR = [8, 13, 24, 11, 46, 17, 14, 10, 12, 12];

    private const JUMLAH_KOLOM = 10;

    private const WARNA_JUDUL_KOLOM = 'D9E1F2';

    private const WARNA_NOMOR_KOLOM = 'EDEDED';

    /**
     * Tulis berkas xlsx dan kembalikan jalurnya (berkas sementara).
     *
     * @param list<array{unit: string, baris: list<list<string>>}> $kelompok
     * @param array{tahun?: string|null, tempat_tanggal?: string, ttd?: array|null, ketahui?: array|null} $info
     */
    public function tulis(array $kelompok, array $info, ?string $logo): string
    {
        $berkas = tempnam(sys_get_temp_dir(), 'daftar_berkas_') . '.xlsx';

        $options = new Options();
        $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, 0, 1));
        $options->setPageMargin(new PageMargin(0.5, 0.4, 0.5, 0.4, 0.3, 0.3));

        $writer = new Writer($options);
        $writer->openToFile($berkas);

        $namaDipakai = [];
        $tinggiKop   = [];

        foreach ($kelompok as $i => $unit) {
            $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($this->namaLembar($unit['unit'], $namaDipakai));

            foreach (self::LEBAR as $kolom => $lebar) {
                $sheet->setColumnWidth($lebar, $kolom + 1);
            }

            $tinggiKop[$i] = $this->tulisLembar($writer, $options, $i, $unit, $info);
        }

        $writer->close();

        if ($logo) {
            $this->sisipkanLogo($berkas, $logo, count($kelompok), $tinggiKop);
        }

        return $berkas;
    }

    /**
     * @return float tinggi baris kop (poin) untuk menakar ukuran logo
     */
    private function tulisLembar(Writer $writer, Options $options, int $lembar, array $unit, array $info): float
    {
        $akhir = self::JUMLAH_KOLOM - 1;
        $baris = 0;

        $tambah = static function (array $sel, ?float $tinggi = null) use ($writer, &$baris): void {
            $row = new Row($sel);
            if ($tinggi) {
                $row->setHeight($tinggi);
            }
            $writer->addRow($row);
            $baris++;
        };
        $gabung = static function (int $dari, int $sampai, ?int $barisKe = null) use ($options, $lembar, &$baris): void {
            $options->mergeCells($dari, $barisKe ?? $baris, $sampai, $barisKe ?? $baris, $lembar);
        };

        $judul = (new Style())->setFontBold()->setFontSize(16)->setCellAlignment(CellAlignment::CENTER)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
        $sub   = (new Style())->setFontBold()->setFontSize(11)->setCellAlignment(CellAlignment::CENTER)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
        $biasa = (new Style())->setFontSize(11)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
        $tebal = (new Style())->setFontBold()->setFontSize(11)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);

        // Kop: logo di kiri (disisipkan kemudian), judul di tengah
        $tinggi = [30, 18, 18];
        $tambah([Cell::fromValue('DAFTAR BERKAS DAN ISI BERKAS', $judul)], $tinggi[0]);
        $gabung(0, $akhir);
        $tambah([Cell::fromValue(DaftarBerkas::identitasDesa(), $sub)], $tinggi[1]);
        $gabung(0, $akhir);
        $tambah([Cell::fromValue(empty($info['tahun']) ? '' : 'TAHUN ' . $info['tahun'], $sub)], $tinggi[2]);
        $gabung(0, $akhir);
        $tambah([Cell::fromValue('')], 8);

        // Unit pengolah
        $tambah([
            Cell::fromValue('Unit Pengolah', $tebal),
            Cell::fromValue(''),
            Cell::fromValue(': ' . DaftarBerkas::teksUnit($unit['unit']), $biasa),
        ], 20);
        $gabung(0, 1);
        $gabung(2, $akhir);

        // Judul kolom
        $garis = new Border(
            new BorderPart(Border::TOP, '000000', Border::WIDTH_THIN),
            new BorderPart(Border::BOTTOM, '000000', Border::WIDTH_THIN),
            new BorderPart(Border::LEFT, '000000', Border::WIDTH_THIN),
            new BorderPart(Border::RIGHT, '000000', Border::WIDTH_THIN),
        );
        $kepala = (new Style())->setFontBold()->setFontSize(10)->setShouldWrapText()->setBorder($garis)
            ->setBackgroundColor(self::WARNA_JUDUL_KOLOM)->setCellAlignment(CellAlignment::CENTER)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
        $nomor = (new Style())->setFontItalic()->setFontSize(9)->setBorder($garis)
            ->setBackgroundColor(self::WARNA_NOMOR_KOLOM)->setCellAlignment(CellAlignment::CENTER);

        $tambah(array_map(static fn ($k) => Cell::fromValue($k, $kepala), DaftarBerkas::KOLOM), 42);
        $tambah(array_map(static fn ($n) => Cell::fromValue((string) $n, $nomor), range(1, self::JUMLAH_KOLOM)), 15);

        // Isi
        $tengah = (new Style())->setFontSize(10)->setShouldWrapText()->setBorder($garis)
            ->setCellAlignment(CellAlignment::CENTER)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
        $kiri = (new Style())->setFontSize(10)->setShouldWrapText()->setBorder($garis)
            ->setCellAlignment(CellAlignment::LEFT)->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
        $rataKiri = [2, 4];

        if ($unit['baris'] === []) {
            $kosong = array_fill(0, self::JUMLAH_KOLOM, Cell::fromValue('', $tengah));
            $kosong[0] = Cell::fromValue('Tidak ada surat masuk', $tengah);
            $tambah($kosong, 20);
            $gabung(0, $akhir);
        }

        foreach ($unit['baris'] as $data) {
            $sel = [];
            foreach ($data as $k => $nilai) {
                // Semua sebagai teks agar "01" dan kode klasifikasi "000" tidak berubah menjadi angka
                $sel[] = Cell::fromValue((string) $nilai, in_array($k, $rataKiri, true) ? $kiri : $tengah);
            }
            $tambah($sel, $this->tinggiBaris($data));
        }

        $this->tulisTtd($tambah, $gabung, $info);

        return array_sum($tinggi);
    }

    private function tulisTtd(callable $tambah, callable $gabung, array $info): void
    {
        if (empty($info['ttd']) && empty($info['ketahui'])) {
            return;
        }

        $tengah = (new Style())->setFontSize(10)->setCellAlignment(CellAlignment::CENTER);
        $garis  = (new Style())->setFontSize(10)->setFontBold()->setFontUnderline()->setCellAlignment(CellAlignment::CENTER);

        $kiri  = $info['ketahui'] ?? null;
        $kanan = $info['ttd'] ?? null;

        $isi = [
            [$kiri ? 'MENGETAHUI' : '', $kanan ? strtoupper((string) ($info['tempat_tanggal'] ?? '')) : '', $tengah],
            [$kiri ? strtoupper($kiri['jabatan']) : '', $kanan ? strtoupper($kanan['jabatan']) : '', $tengah],
            ['', '', $tengah],
            ['', '', $tengah],
            ['', '', $tengah],
            [$kiri ? strtoupper($kiri['nama']) : '', $kanan ? strtoupper($kanan['nama']) : '', $garis],
            [$kiri ? $kiri['nip'] : '', $kanan ? $kanan['nip'] : '', $tengah],
        ];

        $tambah([Cell::fromValue('')]);

        foreach ($isi as [$a, $b, $gaya]) {
            $sel    = array_fill(0, self::JUMLAH_KOLOM, Cell::fromValue(''));
            $sel[1] = Cell::fromValue($a, $gaya);
            $sel[6] = Cell::fromValue($b, $gaya);
            $tambah($sel);
            $gabung(1, 3);
            $gabung(6, 9);
        }
    }

    /**
     * Perkiraan tinggi baris isi (poin) karena Excel tidak menyesuaikan tinggi baris secara otomatis saat dibuka.
     */
    private function tinggiBaris(array $data): float
    {
        $baris = 1;

        foreach ($data as $k => $nilai) {
            $muat = max(1, (int) floor(self::LEBAR[$k] * 1.25));
            $n    = 0;

            foreach (preg_split('/\R/', (string) $nilai) as $potong) {
                $n += max(1, (int) ceil(mb_strlen($potong) / $muat));
            }
            $baris = max($baris, $n);
        }

        return max(18, $baris * 13 + 5);
    }

    /**
     * Nama lembar kerja: maks. 31 huruf, tanpa karakter terlarang, unik.
     */
    private function namaLembar(string $unit, array &$dipakai): string
    {
        $nama = trim(preg_replace('/[\\\\\/\?\*\[\]:\']/', ' ', $unit ?: 'Daftar Berkas'));
        $nama = mb_substr($nama === '' ? 'Daftar Berkas' : $nama, 0, 31);
        $asli = $nama;

        for ($i = 2; in_array(mb_strtolower($nama), $dipakai, true); $i++) {
            $nama = mb_substr($asli, 0, 31 - strlen(" {$i}")) . " {$i}";
        }
        $dipakai[] = mb_strtolower($nama);

        return $nama;
    }

    /**
     * Sisipkan logo ke setiap lembar kerja (xl/drawings + relasi + jenis isi).
     *
     * @param array<int, float> $tinggiKop
     */
    private function sisipkanLogo(string $berkas, string $logo, int $jumlahLembar, array $tinggiKop): void
    {
        $png = $this->logoPng($logo);
        if ($png === null) {
            return;
        }
        [$lebarAsli, $tinggiAsli] = $png['ukuran'];

        $zip = new ZipArchive();
        if ($zip->open($berkas) !== true) {
            throw new RuntimeException('Berkas Excel tidak bisa dibuka untuk menyisipkan logo.');
        }

        $zip->addFromString('xl/media/logo_desa.png', $png['data']);

        for ($n = 1; $n <= $jumlahLembar; $n++) {
            // Tinggi logo = tinggi kop (poin -> piksel 96 dpi), dikurangi sedikit ruang
            $tinggiPx = max(40, (int) round(($tinggiKop[$n - 1] ?? 66) * 96 / 72) - 4);
            $lebarPx  = (int) round($tinggiPx * $lebarAsli / max(1, $tinggiAsli));
            $cx       = $lebarPx * 9525;
            $cy       = $tinggiPx * 9525;

            $zip->addFromString("xl/drawings/drawing{$n}.xml", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>38100</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>19050</xdr:rowOff></xdr:from>'
                . "<xdr:ext cx=\"{$cx}\" cy=\"{$cy}\"/>"
                . '<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="Logo Desa"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
                . '<xdr:blipFill><a:blip r:embed="rIdLogo"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                . "<xdr:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></xdr:spPr>"
                . '</xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>');

            $zip->addFromString("xl/drawings/_rels/drawing{$n}.xml.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rIdLogo" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo_desa.png"/>'
                . '</Relationships>');

            $relasi = "xl/worksheets/_rels/sheet{$n}.xml.rels";
            $isi    = $zip->getFromName($relasi) ?: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>';
            $isi    = str_replace('</Relationships>', "<Relationship Id=\"rIdLogoDrawing\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing\" Target=\"../drawings/drawing{$n}.xml\"/></Relationships>", $isi);
            $zip->addFromString($relasi, $isi);

            $lembar = "xl/worksheets/sheet{$n}.xml";
            $xml    = (string) $zip->getFromName($lembar);
            $xml    = str_contains($xml, '<legacyDrawing')
                ? preg_replace('/<legacyDrawing\b/', '<drawing r:id="rIdLogoDrawing"/><legacyDrawing', $xml, 1)
                : str_replace('</worksheet>', '<drawing r:id="rIdLogoDrawing"/></worksheet>', $xml);
            $zip->addFromString($lembar, $xml);
        }

        $jenis = (string) $zip->getFromName('[Content_Types].xml');
        $tambahan = str_contains($jenis, 'Extension="png"') ? '' : '<Default Extension="png" ContentType="image/png"/>';
        for ($n = 1; $n <= $jumlahLembar; $n++) {
            $tambahan .= "<Override PartName=\"/xl/drawings/drawing{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.drawing+xml\"/>";
        }
        $zip->addFromString('[Content_Types].xml', str_replace('</Types>', $tambahan . '</Types>', $jenis));

        $zip->close();
    }

    /**
     * Ubah logo (png/jpg/gif/webp) menjadi PNG berukuran wajar.
     *
     * @return array{data: string, ukuran: array{0: int, 1: int}}|null
     */
    private function logoPng(string $logo): ?array
    {
        $info = @getimagesize($logo);
        if (! $info) {
            return null;
        }

        if ($info[2] === IMAGETYPE_PNG && $info[1] <= 400) {
            return ['data' => (string) file_get_contents($logo), 'ukuran' => [$info[0], $info[1]]];
        }

        if (! function_exists('imagecreatefromstring') || ! ($gambar = @imagecreatefromstring((string) file_get_contents($logo)))) {
            return $info[2] === IMAGETYPE_PNG ? ['data' => (string) file_get_contents($logo), 'ukuran' => [$info[0], $info[1]]] : null;
        }

        $tinggi = min(400, $info[1]);
        $lebar  = (int) max(1, round($info[0] * $tinggi / max(1, $info[1])));
        $kecil  = imagecreatetruecolor($lebar, $tinggi);
        imagealphablending($kecil, false);
        imagesavealpha($kecil, true);
        imagefill($kecil, 0, 0, imagecolorallocatealpha($kecil, 0, 0, 0, 127));
        imagecopyresampled($kecil, $gambar, 0, 0, 0, 0, $lebar, $tinggi, $info[0], $info[1]);

        ob_start();
        imagepng($kecil);
        $data = (string) ob_get_clean();

        return ['data' => $data, 'ukuran' => [$lebar, $tinggi]];
    }
}
