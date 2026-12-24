<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 3): warga pelapak mengelola lapak dan produknya sendiri.
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Modules\Lapak\Models\Pelapak;
use Modules\Lapak\Models\Produk;
use Modules\Lapak\Models\ProdukKategori;
use Modules\ApiSatima\Models\ApiWarga;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Sama dengan menu Produk Layanan Mandiri: warga mendaftar sebagai pelapak, lalu (setelah diverifikasi desa)
 * menambah dan mengubah produknya. Setiap produk baru atau yang diubah menunggu verifikasi desa lagi.
 */
class LapakWargaController extends ApiController
{
    public function lapak(Request $request): JsonResponse
    {
        $warga   = $this->akunWarga($request);
        $pelapak = $this->pelapak($warga);

        return $this->ok($this->ringkasLapak($pelapak));
    }

    /**
     * Daftar sebagai pelapak (status menunggu verifikasi desa) atau ubah telepon/lokasi lapak.
     */
    public function simpanLapak(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);
        $this->pastikanLapakAda();

        $data = $request->validate([
            'telepon' => ['required', 'regex:/^(\+62|62|0)[0-9]{8,13}$/'],
            'lat'     => ['nullable', 'numeric', 'between:-90,90'],
            'lng'     => ['nullable', 'numeric', 'between:-180,180'],
            'zoom'    => ['nullable', 'integer', 'between:1,22'],
        ]);

        $isi = [
            'id_pend' => $warga->id_pend,
            'telepon' => bilangan($data['telepon']),
            'lat'     => isset($data['lat']) ? (string) $data['lat'] : null,
            'lng'     => isset($data['lng']) ? (string) $data['lng'] : null,
            'zoom'    => (int) ($data['zoom'] ?? 16),
        ];

        $pelapak = $this->pelapak($warga);
        if ($pelapak) {
            $pelapak->update($isi);
            $kode = 200;
        } else {
            Pelapak::create($isi + ['status' => 0]);
            $kode = 201;
        }

        return $this->ok($this->ringkasLapak($this->pelapak($warga)), $kode);
    }

    public function produk(Request $request): JsonResponse
    {
        $pelapak = $this->pelapakTerdaftar($this->akunWarga($request));

        $query = Produk::with(['kategori'])->where('id_pelapak', $pelapak->id)->orderByDesc('updated_at')->orderByDesc('id');

        return $this->ok($this->paginasi($request, $query, fn (Produk $p): array => $this->ringkasProduk($p)));
    }

    public function produkDetail(Request $request, int $id): JsonResponse
    {
        $pelapak = $this->pelapakTerdaftar($this->akunWarga($request));

        return $this->ok($this->ringkasProduk($this->produkMilik($pelapak, $id)));
    }

    public function tambahProduk(Request $request): JsonResponse
    {
        $pelapak = $this->pelapakAktif($this->akunWarga($request));

        $batas = (int) setting('jumlah_pengajuan_produk');
        if ($batas > 0 && $this->produkHariIni($pelapak) >= $batas) {
            $this->gagal("Anda telah mencapai jumlah maksimal {$batas} produk / hari yang dapat didaftarkan.", 429);
        }

        $data = $this->validasi($request, true);
        $foto = $this->simpanFoto($request, [], $data['nama']);

        $produk = Produk::create($this->isi($data, $pelapak) + ['foto' => $foto === [] ? null : json_encode($foto)]);

        return $this->ok($this->ringkasProduk($produk->fresh(['kategori'])), 201);
    }

    /**
     * Ubah produk (multipart). foto_lama[] = nama foto lama yang dipertahankan (bila tidak dikirim, semua foto lama
     * dipertahankan); foto[] = foto baru yang ditambahkan.
     */
    public function ubahProduk(Request $request, int $id): JsonResponse
    {
        $pelapak = $this->pelapakAktif($this->akunWarga($request));
        $produk  = $this->produkMilik($pelapak, $id);

        $data = $this->validasi($request, false);

        $lama   = $this->daftarFoto($produk->foto);
        $simpan = $request->has('foto_lama')
            ? array_values(array_intersect($lama, array_map('basename', array_filter((array) $request->input('foto_lama'), 'is_string'))))
            : $lama;

        $foto = $this->simpanFoto($request, $simpan, $data['nama']);

        foreach (array_diff($lama, $foto) as $hapus) {
            @unlink(FCPATH . LOKASI_PRODUK . basename($hapus));
        }

        $produk->update($this->isi($data, $pelapak) + ['foto' => $foto === [] ? null : json_encode($foto)]);

        return $this->ok($this->ringkasProduk($produk->fresh(['kategori'])));
    }

    // ----------------------------------------------------------------------------

    private function pelapak(ApiWarga $warga): ?Pelapak
    {
        $this->pastikanLapakAda();

        return Pelapak::where('id_pend', $warga->id_pend)->first();
    }

    private function pelapakTerdaftar(ApiWarga $warga): Pelapak
    {
        $pelapak = $this->pelapak($warga);
        if (! $pelapak) {
            $this->gagal('Anda belum terdaftar sebagai pelapak. Silakan daftar dulu di menu Lapak Saya.', 403);
        }

        return $pelapak;
    }

    private function pelapakAktif(ApiWarga $warga): Pelapak
    {
        $pelapak = $this->pelapakTerdaftar($warga);
        if ((int) $pelapak->status !== 1) {
            $this->gagal('Pendaftaran lapak Anda masih menunggu verifikasi desa.', 403);
        }

        return $pelapak;
    }

    private function produkMilik(Pelapak $pelapak, int $id): Produk
    {
        $produk = Produk::with(['kategori'])->where('id_pelapak', $pelapak->id)->find($id);
        if (! $produk instanceof Produk) {
            $this->gagal('Produk tidak ditemukan.', 404);
        }

        return $produk;
    }

    private function produkHariIni(Pelapak $pelapak): int
    {
        return Produk::where('id_pelapak', $pelapak->id)->whereDate('created_at', date('Y-m-d'))->count();
    }

    private function maksFoto(): int
    {
        return max(1, (int) (setting('banyak_foto_tiap_produk') ?: 3));
    }

    /**
     * @return array<string, mixed>
     */
    private function validasi(Request $request, bool $baru): array
    {
        $data = $request->validate([
            'nama'               => ['required', 'string', 'max:255'],
            'id_produk_kategori' => ['required', 'integer'],
            'harga'              => ['required', 'integer', 'min:0', 'max:2000000000'],
            'satuan'             => ['required', 'string', 'max:20'],
            'tipe_potongan'      => ['nullable', 'integer', 'in:1,2'],
            'potongan'           => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'deskripsi'          => ['nullable', 'string', 'max:5000'],
            'foto'               => ['nullable', 'array', 'max:' . $this->maksFoto()],
            'foto.*'             => ['file', 'mimes:jpg,jpeg,png,webp', 'max:' . $this->batasUnggahKb(2)],
            'foto_lama'          => ['nullable', 'array'],
        ], [
            'foto.max'     => 'Jumlah foto melebihi batas ' . $this->maksFoto() . ' foto.',
            'foto.*.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'foto.*.max'   => 'Ukuran foto terlalu besar.',
        ]);

        $kategoriAktif = ProdukKategori::where('id', (int) $data['id_produk_kategori'])->where('status', 1)->exists();
        if (! $kategoriAktif) {
            abort(response()->json(['message' => 'Kategori produk tidak dikenal.', 'errors' => ['id_produk_kategori' => ['Kategori produk tidak dikenal.']]], 422));
        }

        $tipe     = (int) ($data['tipe_potongan'] ?? 0);
        $potongan = (int) ($data['potongan'] ?? 0);
        if ($tipe === 1 && $potongan > 100) {
            abort(response()->json(['message' => 'Persentase potongan harus di antara 0 dan 100.', 'errors' => ['potongan' => ['Persentase potongan harus di antara 0 dan 100.']]], 422));
        }
        if ($tipe === 2 && $potongan > (int) $data['harga']) {
            abort(response()->json(['message' => 'Potongan tidak boleh melebihi harga.', 'errors' => ['potongan' => ['Potongan tidak boleh melebihi harga.']]], 422));
        }

        $data['nama'] = trim(strip_tags((string) $data['nama']));
        if ($data['nama'] === '') {
            abort(response()->json(['message' => 'Nama produk wajib diisi.', 'errors' => ['nama' => ['Nama produk wajib diisi.']]], 422));
        }

        return $data;
    }

    /**
     * Kolom produk. Status selalu kembali menunggu verifikasi desa, seperti Layanan Mandiri.
     *
     * @return array<string, mixed>
     */
    private function isi(array $data, Pelapak $pelapak): array
    {
        $tipe = (int) ($data['tipe_potongan'] ?? 0);

        return [
            'id_pelapak'         => $pelapak->id,
            'nama'               => judul($data['nama']),
            'id_produk_kategori' => (int) $data['id_produk_kategori'],
            'harga'              => (int) $data['harga'],
            'satuan'             => alfanumerik_spasi($data['satuan']),
            'tipe_potongan'      => $tipe ?: 1,
            'potongan'           => $tipe ? (int) ($data['potongan'] ?? 0) : 0,
            'deskripsi'          => bersihkan_xss((string) ($data['deskripsi'] ?? '')),
            'status'             => 0,
        ];
    }

    /**
     * @param list<string> $simpan
     *
     * @return list<string>
     */
    private function simpanFoto(Request $request, array $simpan, string $nama): array
    {
        $baru = $request->file('foto', []);
        $baru = is_array($baru) ? $baru : [$baru];
        if (count($simpan) + count($baru) > $this->maksFoto()) {
            abort(response()->json(['message' => 'Jumlah foto melebihi batas ' . $this->maksFoto() . ' foto.', 'errors' => ['foto' => ['Jumlah foto melebihi batas.']]], 422));
        }

        foreach ($baru as $berkas) {
            $simpan[] = $this->simpanGambar($berkas, LOKASI_PRODUK, $nama);
        }

        return array_values($simpan);
    }

    /**
     * @return list<string>
     */
    private function daftarFoto(mixed $foto): array
    {
        $daftar = json_decode((string) $foto, true);

        return is_array($daftar) ? array_values(array_filter($daftar, static fn ($f): bool => is_string($f) && $f !== '')) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasLapak(?Pelapak $pelapak): array
    {
        $kategori = ProdukKategori::where('status', 1)->orderBy('kategori')->get(['id', 'kategori'])
            ->map(static fn ($k): array => ['id' => (int) $k->id, 'nama' => $k->kategori])->values();

        try {
            $satuan = (new Produk())->listSatuan();
        } catch (Throwable) {
            $satuan = [];
        }

        $batas = (int) setting('jumlah_pengajuan_produk');

        return [
            'terdaftar'       => (bool) $pelapak,
            'status'          => $pelapak ? ((int) $pelapak->status === 1 ? 'aktif' : 'menunggu_verifikasi') : null,
            'telepon'         => $pelapak?->telepon,
            'lat'             => $pelapak?->lat ?: null,
            'lng'             => $pelapak?->lng ?: null,
            'zoom'            => $pelapak ? (int) $pelapak->zoom : null,
            'jumlah_produk'   => $pelapak ? Produk::where('id_pelapak', $pelapak->id)->count() : 0,
            'batas_per_hari'  => $batas,
            'sisa_hari_ini'   => $pelapak && $batas > 0 ? max(0, $batas - $this->produkHariIni($pelapak)) : null,
            'maks_foto'       => $this->maksFoto(),
            'kategori'        => $kategori,
            'satuan'          => array_values(array_filter((array) $satuan, static fn ($s): bool => is_string($s) && $s !== '')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasProduk(Produk $p): array
    {
        $harga    = (float) $p->harga;
        $potongan = (float) $p->potongan;
        $akhir    = $potongan > 0 ? ((int) $p->tipe_potongan === 1 ? $harga - ($harga * $potongan / 100) : $harga - $potongan) : $harga;

        return [
            'id'          => (int) $p->id,
            'nama'        => $p->nama,
            'kategori'    => $p->kategori?->kategori,
            'kategori_id' => (int) $p->id_produk_kategori,
            'harga'       => $harga,
            'harga_akhir' => max(0, $akhir),
            'potongan'    => $potongan > 0 ? ['nilai' => $potongan, 'tipe' => (int) $p->tipe_potongan === 1 ? 'persen' : 'nominal'] : null,
            'satuan'      => $p->satuan,
            'deskripsi'   => $p->deskripsi,
            'status'      => (int) $p->status === 1 ? 'aktif' : 'menunggu_verifikasi',
            'foto'        => collect($this->daftarFoto($p->foto))
                ->filter(static fn (string $f): bool => is_file(FCPATH . LOKASI_PRODUK . basename($f)))
                ->map(static fn (string $f): array => ['nama' => basename($f), 'url' => base_url(LOKASI_PRODUK . basename($f))])->values(),
            'diubah'      => $this->waktu($p->getRawOriginal('updated_at')),
        ];
    }

    private function pastikanLapakAda(): void
    {
        try {
            $ada = Schema::hasTable('produk') && Schema::hasTable('pelapak') && Schema::hasTable('produk_kategori');
        } catch (Throwable) {
            $ada = false;
        }
        if (! $ada) {
            $this->gagal('Fitur lapak tidak tersedia di desa ini.', 404);
        }
    }
}
